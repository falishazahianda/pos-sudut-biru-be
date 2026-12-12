
-- =====================================================
-- POS SUDUT BIRU
-- Database Seeder
-- Database: sudut_biru_pos
-- DBMS: MySQL / MariaDB
--
-- Initial Data:
-- 3 Users
-- 6 Menus
-- 10 Inventory Items
-- 32 Recipes
--
-- Import only into a newly initialized database.
-- =====================================================

USE sudut_biru_pos;

START TRANSACTION;

-- =====================================================
-- 1. USERS
-- Akun awal Admin dan Kasir
-- Default password testing: 123456781010
-- =====================================================

INSERT INTO users (
    name,
    username,
    email,
    password_hash,
    role,
    is_active
) VALUES
(
    'Feylisha Azzahra',
    'feylisha.admin',
    'azzahrafeylisha@gmail.com',
    '$2y$12$kKm6LQVTfi8Jqfv5/tFUVuvRGe.vLXZ47NzdJR/iC/9dKBHdlOkwC',
    'admin',
    1
),
(
    'Dimas Saputra',
    'dimas.kasir',
    'nasywahaura04@gmail.com',
    '$2y$12$6pWqJpyx37CxcLCTapYzFe1yM8O4pl4rh7Xp5YP5kZmDmOzjYkPFi',
    'kasir',
    1
),
(
    'Falisha Zahianda',
    'falisha.kasir',
    'falishaza@gmail.com',
    '$2y$12$uX1vMwmVwNxGPxGaLPS34u/WVPCImnjoyKKFSAJrfCDuHk9WHq4cK',
    'kasir',
    1
);


-- =====================================================
-- 2. MENUS
-- Daftar menu awal Sudut Biru
-- Harga sudah termasuk pajak
-- =====================================================

INSERT INTO menus (
    kode_menu,
    nama_menu,
    kategori,
    harga,
    is_favorit,
    is_active
) VALUES
('BR-001', 'Cappuccino',       'Coffee',     28000, 1, 1),
('BR-002', 'Americano',        'Coffee',     22000, 1, 1),
('BR-003', 'Cafe Latte',       'Coffee',     30000, 1, 1),
('BR-004', 'Matcha Latte',     'Non-Coffee', 32000, 1, 1),
('BR-005', 'Butter Croissant', 'Bakery',     20000, 1, 1),
('BR-006', 'Chocolate',        'Non-Coffee', 30000, 1, 1);


-- =====================================================
-- 3. INVENTORY ITEMS
-- Stok awal bahan baku dan produk bakery
-- Digunakan untuk simulasi persediaan dari sistem SCM
-- =====================================================

INSERT INTO inventory_items (
    nama_item,
    tipe,
    satuan,
    stok,
    minimum_stok
) VALUES
('Coffee Beans',     'bahan',  'g',   2400,  500),
('Sugar',            'bahan',  'g',   3200,  500),
('Creamer',          'bahan',  'g',    450,  250),
('Cup',              'bahan',  'pcs',   20,    5),
('Milk',             'bahan',  'ml',  6000, 1000),
('Matcha Powder',    'bahan',  'g',    300,  100),
('Chocolate Powder', 'bahan',  'g',    450,  100),
('Butter Croissant', 'produk', 'pcs',    8,    5),
('Ice Cube',         'bahan',  'g',   5000, 1000),
('Mineral Water',    'bahan',  'ml', 10000, 2000);


-- =====================================================
-- 4. RECIPES
-- SOP penggunaan bahan baku setiap menu
--
-- Modifier Type:
-- none  = jumlah bahan tetap
-- sugar = mengikuti pilihan sugar level
-- ice   = mengikuti pilihan ice level
--
-- Modifier Level:
-- no     = 0%
-- less   = 60%
-- normal = 100%
-- =====================================================


-- =====================================================
-- 4.1 CAPPUCCINO
-- Menu Code: BR-001
-- Total: 7 komponen resep
-- =====================================================

INSERT INTO recipes (
    menu_id,
    inventory_item_id,
    jumlah_bahan,
    modifier_type
)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Coffee Beans'  THEN 18
        WHEN 'Milk'          THEN 100
        WHEN 'Creamer'       THEN 10
        WHEN 'Sugar'         THEN 15
        WHEN 'Ice Cube'      THEN 100
        WHEN 'Mineral Water' THEN 40
        WHEN 'Cup'           THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar'    THEN 'sugar'
        WHEN i.nama_item = 'Ice Cube' THEN 'ice'
        ELSE 'none'
    END
FROM menus m
CROSS JOIN inventory_items i
WHERE m.kode_menu = 'BR-001'
AND i.nama_item IN (
    'Coffee Beans',
    'Milk',
    'Creamer',
    'Sugar',
    'Ice Cube',
    'Mineral Water',
    'Cup'
);


-- =====================================================
-- 4.2 AMERICANO
-- Menu Code: BR-002
-- Total: 5 komponen resep
-- =====================================================

INSERT INTO recipes (
    menu_id,
    inventory_item_id,
    jumlah_bahan,
    modifier_type
)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Coffee Beans'  THEN 18
        WHEN 'Mineral Water' THEN 180
        WHEN 'Sugar'         THEN 15
        WHEN 'Ice Cube'      THEN 100
        WHEN 'Cup'           THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar'    THEN 'sugar'
        WHEN i.nama_item = 'Ice Cube' THEN 'ice'
        ELSE 'none'
    END
FROM menus m
CROSS JOIN inventory_items i
WHERE m.kode_menu = 'BR-002'
AND i.nama_item IN (
    'Coffee Beans',
    'Mineral Water',
    'Sugar',
    'Ice Cube',
    'Cup'
);


-- =====================================================
-- 4.3 CAFE LATTE
-- Menu Code: BR-003
-- Total: 6 komponen resep
-- =====================================================

INSERT INTO recipes (
    menu_id,
    inventory_item_id,
    jumlah_bahan,
    modifier_type
)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Coffee Beans'  THEN 18
        WHEN 'Milk'          THEN 150
        WHEN 'Sugar'         THEN 20
        WHEN 'Ice Cube'      THEN 100
        WHEN 'Mineral Water' THEN 40
        WHEN 'Cup'           THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar'    THEN 'sugar'
        WHEN i.nama_item = 'Ice Cube' THEN 'ice'
        ELSE 'none'
    END
FROM menus m
CROSS JOIN inventory_items i
WHERE m.kode_menu = 'BR-003'
AND i.nama_item IN (
    'Coffee Beans',
    'Milk',
    'Sugar',
    'Ice Cube',
    'Mineral Water',
    'Cup'
);


-- =====================================================
-- 4.4 MATCHA LATTE
-- Menu Code: BR-004
-- Total: 6 komponen resep
-- =====================================================

INSERT INTO recipes (
    menu_id,
    inventory_item_id,
    jumlah_bahan,
    modifier_type
)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Matcha Powder' THEN 8
        WHEN 'Milk'          THEN 150
        WHEN 'Sugar'         THEN 20
        WHEN 'Ice Cube'      THEN 100
        WHEN 'Mineral Water' THEN 40
        WHEN 'Cup'           THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar'    THEN 'sugar'
        WHEN i.nama_item = 'Ice Cube' THEN 'ice'
        ELSE 'none'
    END
FROM menus m
CROSS JOIN inventory_items i
WHERE m.kode_menu = 'BR-004'
AND i.nama_item IN (
    'Matcha Powder',
    'Milk',
    'Sugar',
    'Ice Cube',
    'Mineral Water',
    'Cup'
);


-- =====================================================
-- 4.5 BUTTER CROISSANT
-- Menu Code: BR-005
-- Total: 1 komponen resep
-- Satu menu menggunakan satu pcs produk
-- Tidak menggunakan sugar atau ice modifier
-- =====================================================

INSERT INTO recipes (
    menu_id,
    inventory_item_id,
    jumlah_bahan,
    modifier_type
)
SELECT
    m.id,
    i.id,
    1,
    'none'
FROM menus m
CROSS JOIN inventory_items i
WHERE m.kode_menu = 'BR-005'
AND i.nama_item = 'Butter Croissant';


-- =====================================================
-- 4.6 CHOCOLATE
-- Menu Code: BR-006
-- Total: 7 komponen resep
-- =====================================================

INSERT INTO recipes (
    menu_id,
    inventory_item_id,
    jumlah_bahan,
    modifier_type
)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Chocolate Powder' THEN 25
        WHEN 'Milk'             THEN 150
        WHEN 'Creamer'          THEN 10
        WHEN 'Sugar'            THEN 15
        WHEN 'Ice Cube'         THEN 100
        WHEN 'Mineral Water'    THEN 40
        WHEN 'Cup'              THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar'    THEN 'sugar'
        WHEN i.nama_item = 'Ice Cube' THEN 'ice'
        ELSE 'none'
    END
FROM menus m
CROSS JOIN inventory_items i
WHERE m.kode_menu = 'BR-006'
AND i.nama_item IN (
    'Chocolate Powder',
    'Milk',
    'Creamer',
    'Sugar',
    'Ice Cube',
    'Mineral Water',
    'Cup'
);


-- =====================================================
-- COMPLETE SEEDING
-- =====================================================

COMMIT;

-- =====================================================
-- END OF SEED.SQL
-- =====================================================
