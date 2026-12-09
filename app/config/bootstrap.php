<?php

declare(strict_types=1);

use App\Utils\Csrf;
use App\Utils\Database;
use App\Utils\Env;
use App\Utils\Session;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

$root = dirname(__DIR__, 2);

Env::load($root . '/.env');

$debug = filter_var($_ENV['APP_DEBUG'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
ini_set('display_errors', $debug ? '1' : '0');
error_reporting($debug ? E_ALL : 0);

Flight::set('flight.allow_method_override', false);
Flight::set('flight.views.restrict_to_path', true);

Session::start($_ENV['SESSION_NAME'] ?? 'mbala_session');

$dbPath = $root . '/' . ($_ENV['DB_PATH'] ?? 'database/mbala.sqlite');
if (!file_exists($dbPath)) {
    // Auto-initialisation si la base SQLite n'existe pas encore
    require_once $root . '/database/init.php';
}

Flight::register('db', PDO::class, ['sqlite:' . $dbPath], function (PDO $db) {
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA foreign_keys = ON;');
});

// Enregistrement de Twig
$loader = new FilesystemLoader($root . '/app/views');
$twig = new Environment($loader, [
    'cache' => false,
    'autoescape' => 'html',
    'strict_variables' => false,
]);

$twig->addGlobal('base_url', '/');
$twig->addGlobal('csp_nonce', bin2hex(random_bytes(16)));
$twig->addFunction(new TwigFunction('csrf_field', fn(): string => Csrf::field(), ['is_safe' => ['html']]));
$twig->addFunction(new TwigFunction('csrf_token', fn(): string => Csrf::token()));
$twig->addFunction(new TwigFunction('current_user', fn(): ?array => Session::user()));
$twig->addFunction(new TwigFunction('flashes', fn(): array => Session::consumeFlashes()));
$twig->addFunction(new TwigFunction('has_role', fn(array $roles): bool => Session::hasRole($roles)));
$twig->addFunction(new TwigFunction('format_ar', fn(float|int|string $amount): string => number_format((float)$amount, 0, ',', ' ') . ' Ar'));

Flight::set('twig', $twig);

Flight::map('renderView', function (string $template, array $data = []): void {
    /** @var Environment $twig */
    $twig = Flight::get('twig');
    $data['current_path'] = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    echo $twig->render($template, $data);
});

// Gestionnaire 404 personnalisé (RG-11)
Flight::map('notFound', function (): void {
    Flight::response()->status(404);
    Flight::renderView('errors/404.twig');
});
