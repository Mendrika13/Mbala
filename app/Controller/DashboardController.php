<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Order;
use App\Utils\Session;
use App\Utils\Validator;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use Flight;

class DashboardController
{
    public function index(): void
    {
        $period = Validator::cleanString($_GET['period'] ?? '30_days', 20);
        if (!in_array($period, ['today', '7_days', '30_days', 'this_month', 'custom'], true)) {
            $period = '30_days';
        }

        [$dateFrom, $dateTo, $periodError] = $this->resolvePeriod($period);
        $user = Session::user();
        $onlyUserId = $user['role'] === 'utilisateur' ? (int)$user['id'] : null;
        $model = new Order();
        $summary = $model->summary($onlyUserId, '', '', $dateFrom, $dateTo);
        $rows = $model->revenueByDay($onlyUserId, $dateFrom, $dateTo);

        Flight::renderView('dashboard/index.twig', [
            'period' => $period,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'period_error' => $periodError,
            'summary' => $summary,
            'chart' => $this->buildChart($dateFrom, $dateTo, $rows),
            'list_query' => http_build_query([
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ]),
            'today_query' => http_build_query([
                'date_from' => gmdate('Y-m-d'),
                'date_to' => gmdate('Y-m-d'),
            ]),
            'pending_query' => http_build_query([
                'status' => 'en_attente',
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ]),
        ]);
    }

    private function resolvePeriod(string $period): array
    {
        $today = new DateTimeImmutable('today');
        $periodError = '';

        if ($period === 'today') {
            return [$today->format('Y-m-d'), $today->format('Y-m-d'), ''];
        }
        if ($period === '7_days') {
            return [$today->modify('-6 days')->format('Y-m-d'), $today->format('Y-m-d'), ''];
        }
        if ($period === 'this_month') {
            return [$today->modify('first day of this month')->format('Y-m-d'), $today->format('Y-m-d'), ''];
        }
        if ($period === 'custom') {
            $from = OrderController::cleanDate((string)($_GET['date_from'] ?? ''));
            $to = OrderController::cleanDate((string)($_GET['date_to'] ?? ''));
            if ($from === '' || $to === '') {
                $periodError = 'Choisissez deux dates valides pour la période personnalisée.';
                return [$today->modify('-29 days')->format('Y-m-d'), $today->format('Y-m-d'), $periodError];
            }
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            return [$from, $to, ''];
        }

        return [$today->modify('-29 days')->format('Y-m-d'), $today->format('Y-m-d'), ''];
    }

    private function buildChart(string $dateFrom, string $dateTo, array $rows): array
    {
        $revenueByDay = [];
        foreach ($rows as $row) {
            $revenueByDay[$row['day']] = (float)$row['revenue'];
        }

        $start = new DateTimeImmutable($dateFrom);
        $end = new DateTimeImmutable($dateTo);
        $period = new DatePeriod($start, new DateInterval('P1D'), $end->modify('+1 day'));
        $values = [];
        foreach ($period as $day) {
            $date = $day->format('Y-m-d');
            $values[] = ['date' => $date, 'revenue' => $revenueByDay[$date] ?? 0.0];
        }

        $max = max(array_column($values, 'revenue'));
        $max = $max > 0 ? $max : 1.0;
        $width = 920;
        $height = 300;
        $left = 74;
        $right = 18;
        $top = 24;
        $bottom = 48;
        $plotWidth = $width - $left - $right;
        $plotHeight = $height - $top - $bottom;
        $count = count($values);
        $slotWidth = $count > 0 ? $plotWidth / $count : $plotWidth;
        $barWidth = max(2, $slotWidth * 0.68);
        $labelStep = max(1, (int)ceil($count / 6));

        $points = [];
        foreach ($values as $index => $value) {
            $barHeight = ($value['revenue'] / $max) * $plotHeight;
            $points[] = [
                'date' => $value['date'],
                'revenue' => $value['revenue'],
                'x' => $left + ($index * $slotWidth) + (($slotWidth - $barWidth) / 2),
                'y' => $top + $plotHeight - $barHeight,
                'width' => $barWidth,
                'height' => $barHeight,
                'show_label' => $index % $labelStep === 0 || $index === $count - 1,
            ];
        }

        return [
            'width' => $width,
            'height' => $height,
            'left' => $left,
            'top' => $top,
            'plot_height' => $plotHeight,
            'max' => $max,
            'points' => $points,
            'ticks' => [1.0, 0.75, 0.5, 0.25, 0.0],
        ];
    }
}
