-- ============================================================
--  VALIDATION DES PRODUITS
--  Script a executer sur la base du client (MySQL 8 / Laragon)
--
--  IMPORTANT : faire une sauvegarde de la base avant execution.
--
--  Effet :
--    - ajoute statut_validation, valide_par, date_validation a `produits`
--    - passe tous les produits existants en VALIDE
--    - les prochains produits crees/modifies seront EN ATTENTE
--    - cree la permission config:produits:validate
--    - l'attribue aux roles Admin / Super ADMIN
-- ============================================================

SET NAMES utf8mb4;

-- 1) Nouvelles colonnes sur les produits
ALTER TABLE `produits`
  ADD COLUMN `statut_validation` ENUM('EN ATTENTE', 'VALIDÉ', 'REJETÉ')
      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'EN ATTENTE'
      AFTER `actif`,
  ADD COLUMN `valide_par` BIGINT UNSIGNED NULL AFTER `statut_validation`,
  ADD COLUMN `date_validation` DATETIME NULL AFTER `valide_par`,
  ADD KEY `produits_statut_validation_index` (`statut_validation`),
  ADD KEY `produits_valide_par_foreign` (`valide_par`),
  ADD CONSTRAINT `produits_valide_par_foreign`
      FOREIGN KEY (`valide_par`) REFERENCES `utilisateurs` (`id`) ON DELETE SET NULL;

-- 2) Les produits deja existants restent valides et utilisables
UPDATE `produits`
SET `statut_validation` = 'VALIDÉ'
WHERE `statut_validation` = 'EN ATTENTE';

-- 3) Permission de validation des produits (inseree seulement si absente)
INSERT INTO `permissions` (`nom`, `code`, `actif`, `created_at`, `updated_at`)
SELECT 'Valider un produit', 'config:produits:validate', 1, NOW(), NOW()
WHERE NOT EXISTS (
  SELECT 1 FROM `permissions` WHERE `code` = 'config:produits:validate'
);

-- 4) Attribuer la permission aux roles administrateurs existants
INSERT IGNORE INTO `role_permission` (`id_role`, `id_permission`, `created_at`, `updated_at`)
SELECT r.id, p.id, NOW(), NOW()
FROM `roles` r
JOIN `permissions` p ON p.code = 'config:produits:validate'
WHERE LOWER(TRIM(r.nom)) IN ('admin', 'super admin', 'super_admin', 'administrateur');
