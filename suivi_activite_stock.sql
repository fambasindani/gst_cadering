-- ============================================================
--  ALERTES D'ACTIVITE : table + permissions
--  A executer sur le serveur (MySQL 8 / Laragon)
-- ============================================================

-- 1) Table de suivi d'activite journaliere du stock
CREATE TABLE IF NOT EXISTS `suivi_activite_stock` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `date_activite` date NOT NULL COMMENT 'Jour controle',
  `nb_entrees` int unsigned NOT NULL DEFAULT '0',
  `nb_sorties` int unsigned NOT NULL DEFAULT '0',
  `nb_mouvements` int unsigned NOT NULL DEFAULT '0',
  `a_alerte` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = aucun mouvement ce jour',
  `statut` enum('NOUVEAU','VU','RESOLU') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'NOUVEAU',
  `commentaire` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `suivi_activite_stock_date_activite_unique` (`date_activite`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Permissions (inserees seulement si elles n'existent pas deja)
INSERT INTO `permissions` (`nom`, `code`, `actif`, `created_at`, `updated_at`)
SELECT 'Voir les alertes d''activite', 'audit:alertes_activite:view', 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `code` = 'audit:alertes_activite:view');

INSERT INTO `permissions` (`nom`, `code`, `actif`, `created_at`, `updated_at`)
SELECT 'Marquer les alertes d''activite', 'audit:alertes_activite:update', 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `permissions` WHERE `code` = 'audit:alertes_activite:update');

-- 3) Lier les permissions aux roles concernes (par nom de role)
INSERT IGNORE INTO `role_permission` (`id_role`, `id_permission`)
SELECT r.id, p.id
FROM `roles` r
JOIN `permissions` p ON p.code IN ('audit:alertes_activite:view', 'audit:alertes_activite:update')
WHERE r.nom IN ('Super ADMIN', 'Admin', 'RESP_STOCK');

-- ============================================================
-- 4) (Optionnel) Remplir la table pour un mois donne
--    Peut se faire soit par la commande :
--      php artisan stock:verifier-activite --from=2026-11-01 --to=2026-11-30
--    soit directement en SQL :
-- ============================================================
-- INSERT INTO suivi_activite_stock
--   (date_activite, nb_entrees, nb_sorties, nb_mouvements, a_alerte, statut, created_at, updated_at)
-- SELECT d.jour,
--   COALESCE(SUM(CASE WHEN t.sens = 1 THEN 1 ELSE 0 END), 0) AS nb_entrees,
--   COALESCE(SUM(CASE WHEN t.sens = -1 THEN 1 ELSE 0 END), 0) AS nb_sorties,
--   COALESCE(COUNT(m.id), 0) AS nb_mouvements,
--   CASE WHEN COUNT(m.id) = 0 THEN 1 ELSE 0 END AS a_alerte,
--   'NOUVEAU', NOW(), NOW()
-- FROM (
--   SELECT DATE('2026-11-01') + INTERVAL (a.n) DAY AS jour
--   FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4
--         UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) a
--   CROSS JOIN (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3) b
-- ) d
-- LEFT JOIN mouvement_stock m
--   ON m.deleted_at IS NULL
--   AND DATE(m.date_mouvement) = d.jour
-- LEFT JOIN type_mouvement t ON t.id = m.id_type_mouvement
-- WHERE d.jour BETWEEN '2026-11-01' AND '2026-11-30'
-- GROUP BY d.jour
-- ON DUPLICATE KEY UPDATE
--   nb_entrees = VALUES(nb_entrees),
--   nb_sorties = VALUES(nb_sorties),
--   nb_mouvements = VALUES(nb_mouvements),
--   a_alerte = VALUES(a_alerte),
--   updated_at = NOW();
