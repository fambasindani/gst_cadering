-- ============================================================
--  CORRECTION DES BONS DE COMMANDE DATES DE JUIN / OCTOBRE 2026
--
--  Contexte :
--    Des bons de commande ont ete saisis avec des dates erronees
--    (15 bons en octobre 2026 + 1 bon en juin 2026). Leurs receptions
--    et lots sont deja REJETES / OBSOLETES : ils faussent uniquement
--    le graphique "Evolution des commandes" du tableau de bord.
--
--  Effet :
--    Archive (soft-delete) les bons actifs dont la date de commande
--    est anterieure au 1er novembre 2026.
--    Le stock et les mouvements ne sont PAS modifies.
--
--  IMPORTANT :
--    - Faire une sauvegarde de la base avant execution.
--    - Le script est idempotent : relance => 0 ligne modifiee.
-- ============================================================

SET NAMES utf8mb4;

-- 1) Controle avant execution : liste des bons qui seront archives
SELECT id, numero_commande, date_commande, statut, statut_validation
FROM `bon_commande`
WHERE `deleted_at` IS NULL
  AND `date_commande` < '2026-11-01'
ORDER BY `date_commande`;

-- 2) Archivage des bons concernes
UPDATE `bon_commande`
SET `deleted_at` = NOW()
WHERE `deleted_at` IS NULL
  AND `date_commande` < '2026-11-01';

-- 3) Controle apres execution : repartition des bons actifs par mois
SELECT YEAR(`date_commande`) AS annee,
       MONTH(`date_commande`) AS mois,
       COUNT(*) AS nombre_bons
FROM `bon_commande`
WHERE `deleted_at` IS NULL
GROUP BY YEAR(`date_commande`), MONTH(`date_commande`)
ORDER BY annee, mois;

-- Resultat attendu apres execution :
--   annee 2026 | mois 11 | 33 bons (Novembre)
--   annee 2026 | mois 12 | 54 bons (Decembre)
