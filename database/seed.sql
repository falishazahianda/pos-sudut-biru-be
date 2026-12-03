USE sudut_biru_pos;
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
    'FA1707',
    'admin@sudutbiru.id',
    '$2y$12$kKm6LQVTfi8Jqfv5/tFUVuvRGe.vLXZ47NzdJR/iC/9dKBHdlOkwC',
    'admin',
    1
),
(
    'Dimas Saputra',
    'DS1708',
    'kasir@sudutbiru.id',
    '$2y$12$6pWqJpyx37CxcLCTapYzFe1yM8O4pl4rh7Xp5YP5kZmDmOzjYkPFi',
    'kasir',
    1
),
(
    'Ayu Lestari',
    'AL1709',
    'ayu@sudutbiru.id',
    '$2y$12$uX1vMwmVwNxGPxGaLPS34u/WVPCImnjoyKKFSAJrfCDuHk9WHq4cK',
    'kasir',
    1
);

-- =====================================================
-- 2. MENUS
-- Daftar menu awal Sudut Biru
-- =====================================================

INSERT INTO menus (
    kode_menu,
    nama_menu,
    kategori,
    harga,
    is_favorit,
    is_active
) VALUES
('BR-001', 'Cappuccino',      'Coffee',     28000, 1, 1),
('BR-002', 'Americano',       'Coffee',     22000, 1, 1),
('BR-003', 'Cafe latte',      'Coffee',     30000, 1, 1),
('BR-004', 'Matcha latte',    'Non-Coffee', 32000, 1, 1),
('BR-005', 'Butter croissant','Bakery',     20000, 1, 1),
('BR-006', 'Chocolate',       'Non-Coffee', 30000, 1, 1);


-- =====================================================
-- 3. INVENTORY ITEMS
-- Stok awal produk bakery
-- Bahan baku minuman ditambahkan setelah SOP tersedia
-- =====================================================


-- =====================================================
-- 4. RECIPES
-- Satu croissant menggunakan satu pcs stok produk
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
JOIN inventory_items i
    ON i.nama_item = 'Butter croissant'
WHERE m.kode_menu = 'BR-005';

-- =====================================================

INSERT INTO inventory_items (nama_item, tipe, satuan, stok, minimum_stok)
VALUES
('Coffee Beans', 'bahan', 'g',   2400,  500),
('Sugar', 'bahan', 'g',   3200,  500),
('Creamer', 'bahan',  'g',    450,  250),
('Cup', 'bahan', 'pcs',    4,    5),
('Milk', 'bahan', 'ml',  6000, 1000),
('Matcha Powder', 'bahan', 'g',    300,  100),
('Chocolate Powder', 'bahan', 'g',      0,  100),
('Butter Croissant', 'produk', 'pcs',    8,    5),
('Ice Cube', 'bahan', 'g',   5000, 1000),
('Mineral Water', 'bahan', 'ml', 10000, 2000);

-- ======================================================
-- MASUKIN RESEP 
-- ====================================================
INSERT INTO recipes
    (menu_id, inventory_item_id, jumlah_bahan, modifier_type)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Coffee Beans' THEN 18
        WHEN 'Milk' THEN 100
        WHEN 'Creamer' THEN 10
        WHEN 'Sugar' THEN 15
        WHEN 'Ice Cube' THEN 100
        WHEN 'Mineral Water' THEN 40
        WHEN 'Cup' THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar' THEN 'sugar'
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

-- RESEP AMERICANO
INSERT INTO recipes
    (menu_id, inventory_item_id, jumlah_bahan, modifier_type)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Coffee Beans' THEN 18
        WHEN 'Mineral Water' THEN 180
        WHEN 'Sugar' THEN 15
        WHEN 'Ice Cube' THEN 100
        WHEN 'Cup' THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar' THEN 'sugar'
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

--- RESEP CAFE LATTE
INSERT INTO recipes
    (menu_id, inventory_item_id, jumlah_bahan, modifier_type)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Coffee Beans' THEN 18
        WHEN 'Milk' THEN 150
        WHEN 'Sugar' THEN 20
        WHEN 'Ice Cube' THEN 100
        when 'Mineral Water' THEN 40
        WHEN 'Cup' THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar' THEN 'sugar'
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

-- RESEP MATCHA LATTE
INSERT INTO recipes
    (menu_id, inventory_item_id, jumlah_bahan, modifier_type)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Matcha Powder' THEN 8
        WHEN 'Milk' THEN 150
        WHEN 'Sugar' THEN 20
        WHEN 'Ice Cube' THEN 100
        WHEN 'Mineral Water' THEN 40
        WHEN 'Cup' THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar' THEN 'sugar'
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

-- BUTTER CROISSANT
INSERT INTO recipes
    (menu_id, inventory_item_id, jumlah_bahan, modifier_type)
SELECT
    m.id,
    i.id,
    1,
    'none'
FROM menus m
CROSS JOIN inventory_items i
WHERE m.kode_menu = 'BR-005'
AND i.nama_item = 'Butter Croissant';

--Chocolate
INSERT INTO recipes
    (menu_id, inventory_item_id, jumlah_bahan, modifier_type)
SELECT
    m.id,
    i.id,
    CASE i.nama_item
        WHEN 'Chocolate Powder' THEN 25
        WHEN 'Milk' THEN 150
        WHEN 'Creamer' THEN 10
        WHEN 'Sugar' THEN 15
        WHEN 'Ice Cube' THEN 100
        WHEN 'Mineral Water' THEN 40
        WHEN 'Cup' THEN 1
    END,
    CASE
        WHEN i.nama_item = 'Sugar' THEN 'sugar'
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
--======================================================

