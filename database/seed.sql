PRAGMA foreign_keys = ON;

INSERT INTO categories (id, name, description) VALUES
(1, 'Hauts & T-shirts', 'T-shirts, polos, chemises et débardeurs pour homme et femme'),
(2, 'Pantalons & Jeans', 'Jeans slim, pantalons chino, cargos et joggers'),
(3, 'Robes & Jupes', 'Robes casual, robes de soirée et jupes midi'),
(4, 'Vestes & Manteaux', 'Blousons, vestes en jean, hoodies et manteaux légers'),
(5, 'Accessoires', 'Ceintures, casquettes, sacs et écharpes');

INSERT INTO products (id, category_id, sku, name, description, size, color, price, stock, is_archived) VALUES
(1, 1, 'MBL-TSH-001', 'T-shirt Coton Bio Mbala', 'T-shirt coupe droite 100% coton peigné', 'M', 'Noir', 35000, 24, 0),
(2, 1, 'MBL-TSH-002', 'T-shirt Coton Bio Mbala', 'T-shirt coupe droite 100% coton peigné', 'L', 'Blanc cassé', 35000, 18, 0),
(3, 1, 'MBL-CHM-003', 'Chemise Lin Léger', 'Chemise manches longues respirante', 'L', 'Beige sable', 68000, 10, 0),
(4, 2, 'MBL-JEA-004', 'Jean Denim Brut', 'Jean coupe regular délavage léger', '40', 'Bleu indigo', 95000, 12, 0),
(5, 2, 'MBL-CHN-005', 'Pantalon Chino Urbain', 'Chino stretch confortable', '42', 'Kaki', 82000, 4, 0),
(6, 3, 'MBL-ROB-006', 'Robe Midi Fleurie', 'Robe fluide ceinturée à motifs botaniques', 'S', 'Terracotta', 110000, 7, 0),
(7, 4, 'MBL-VST-007', 'Veste Denim Oversize', 'Veste en jean épais avec poches poitrine', 'L', 'Bleu délavé', 145000, 3, 0),
(8, 4, 'MBL-HOD-008', 'Hoodie Molleton Signature', 'Sweat à capuche épais broderie Mbala', 'XL', 'Ambre', 98000, 15, 0),
(9, 5, 'MBL-CAS-009', 'Casquette Broderie Mbala', 'Casquette 6 panneaux coton sergé', 'Unique', 'Noir', 28000, 30, 0);

INSERT INTO customers (id, full_name, phone, email, address, notes) VALUES
(1, 'Rabe Nirina', '034 12 345 67', 'nirina.rabe@example.mg', 'Analakely, Antananarivo', 'Cliente fidèle, préfère les matières naturelles'),
(2, 'Rakoto Jean-Luc', '032 98 765 43', 'jeanluc.rakoto@example.mg', 'Ivandry, Antananarivo', 'Achats réguliers tenues casual'),
(3, 'Rasoa Mbolatiana', '033 45 678 90', 'mbola.rasoa@example.mg', 'Andoharanofotsy, Antananarivo', 'Taille S/M en hauts'),
(4, 'Randria Tiana', '034 55 112 23', 'tiana.randria@example.mg', 'Mahamasina, Antananarivo', NULL),
(5, 'Andrianina Hery', '032 11 223 34', NULL, 'Ambohimanarina, Antananarivo', 'Contact uniquement par téléphone');
