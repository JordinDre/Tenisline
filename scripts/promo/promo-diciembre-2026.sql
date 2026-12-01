-- Promo por pares — diciembre 2026
-- precio_liquidacion  = % con 1 par
-- precio_segundo_par  = % con 2 pares o más (cada par con su %)
-- Con los dos > 0 el sistema aplica la promo solo al agregar el producto en la venta.
--
-- Correr la sección 1 una sola vez el 1 de diciembre; la sección 3 el 1 de enero.

-- ============================================================================
-- 1. RESPALDO (antes de tocar nada)
-- ============================================================================
CREATE TABLE IF NOT EXISTS promo_dic2026_respaldo AS
SELECT id, precio_venta, precio_liquidacion, precio_segundo_par FROM productos;

-- ============================================================================
-- 2. CARGA
-- Los productos que ya tienen liquidación propia (precio_liquidacion > 0) no se tocan.
-- ============================================================================

-- 2.1 Marcas generales: 15% / 25%
UPDATE productos p JOIN marcas m ON m.id = p.marca_id
SET p.precio_liquidacion = 15, p.precio_segundo_par = 25
WHERE m.marca IN ('ADIDAS','ASICS','JORDAN','NIKE','PUMA','REEBOK','SKECHERS',
                  'SALOMON','ALTRA','LACOSTE','MIZUNO','SAUCONY','NEW BALANCE')
  AND COALESCE(p.precio_liquidacion, 0) = 0;

-- 2.2 Brooks: 15% / 35%
UPDATE productos p JOIN marcas m ON m.id = p.marca_id
SET p.precio_liquidacion = 15, p.precio_segundo_par = 35
WHERE m.marca = 'BROOKS' AND COALESCE(p.precio_liquidacion, 0) = 0;

-- 2.3 On, Hoka, Placa C., botas: 15% / 25%  (On Roger va aparte en 2.4)
UPDATE productos p JOIN marcas m ON m.id = p.marca_id
SET p.precio_liquidacion = 15, p.precio_segundo_par = 25
WHERE m.marca IN ('ON','HOKA') AND COALESCE(p.precio_liquidacion, 0) = 0;

-- 2.4 On Roger: 15% / 30%
UPDATE productos p JOIN marcas m ON m.id = p.marca_id
SET p.precio_segundo_par = 30
WHERE m.marca = 'ON' AND p.descripcion LIKE '%ROGER%' AND p.precio_segundo_par = 25;

-- 2.5 Niño e Infante: 15% / 30% (cualquier marca)
UPDATE productos
SET precio_liquidacion = 15, precio_segundo_par = 30
WHERE genero IN ('NIÑO','INFANTE') AND COALESCE(precio_liquidacion, 0) = 0;

-- 2.6 Precio fijo (no cuentan para los 2 pares, sin %)
UPDATE productos SET precio_venta = 198.50, precio_liquidacion = 0, precio_segundo_par = 0
WHERE marchamo = 'rojo';

UPDATE productos p JOIN marcas m ON m.id = p.marca_id
SET p.precio_venta = 300.00, p.precio_liquidacion = 0, p.precio_segundo_par = 0
WHERE m.marca = 'CAT' AND p.descripcion LIKE 'BOTA%';

-- Revisión
SELECT precio_liquidacion, precio_segundo_par, COUNT(*) productos
FROM productos GROUP BY precio_liquidacion, precio_segundo_par ORDER BY productos DESC;

-- ============================================================================
-- 3. FIN DE LA PROMO (1 de enero): regresa todo como estaba
-- ============================================================================
-- UPDATE productos p JOIN promo_dic2026_respaldo r ON r.id = p.id
-- SET p.precio_venta = r.precio_venta,
--     p.precio_liquidacion = r.precio_liquidacion,
--     p.precio_segundo_par = r.precio_segundo_par;
-- DROP TABLE promo_dic2026_respaldo;
