<?php

namespace App\Http\Controllers\Api\Rapport;

use App\Http\Controllers\Controller;
use App\Models\BonCommande;
use App\Models\LigneCommande;
use App\Models\Lot;
use App\Models\MouvementStock;
use App\Models\Produit;
use App\Models\Partenaire;
use App\Models\Retour;
use App\Models\Inventaire;
use App\Models\Categorie;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RapportController extends Controller
{
    /**
     * Trie un tableau de lignes par nom de produit (ordre alphabétique, insensible aux accents et à la casse),
     * en regroupant les catégories : Food et autres d'abord, « Lessiviel » en dernier.
     */
    private function trierAlphabetique(array &$lignes, string $champ = 'designation'): void
    {
        $collator = new \Collator('fr_FR');
        $collator->setStrength(\Collator::PRIMARY);
        usort($lignes, function ($a, $b) use ($champ, $collator) {
            $aLessiviel = (($a['categorie'] ?? '') === 'Lessiviel') ? 1 : 0;
            $bLessiviel = (($b['categorie'] ?? '') === 'Lessiviel') ? 1 : 0;
            if ($aLessiviel !== $bLessiviel) {
                return $aLessiviel - $bLessiviel;
            }
            return $collator->compare((string)($a[$champ] ?? ''), (string)($b[$champ] ?? ''));
        });
    }

    /**
     * Calcul automatique du tableau de variation stock
     */
    public function variationStockCalcul(Request $request)
    {
        try {
            // Réutilise exactement le calcul du Rapport de stock (stock à la date de fin,
            // prix moyen pondéré historique par produit) pour garantir des montants cohérents.
            $stockPayload = $this->rapportStock($request)->getData(true);
            $lignes = $stockPayload['data']['lignes'] ?? [];

            $lessivielNames = ['lessiviel', 'linge & textile', 'hygiène & entretien', 'hygiene & entretien'];
            $estLessiviel = function ($categorie) use ($lessivielNames) {
                return in_array(mb_strtolower(trim((string) $categorie)), $lessivielNames, true);
            };

            $stockInitialFood = 0;
            $stockInitialLessiviels = 0;
            $achatsFood = 0;
            $achatsLessiviels = 0;
            $consoFood = 0;
            $consoLessiviels = 0;
            $prixParCode = [];

            foreach ($lignes as $ligne) {
                $valeurInitiale = (float) ($ligne['valeur_initiale'] ?? 0);
                $valeurEntree = (float) ($ligne['valeur_entree'] ?? 0);
                $valeurSortie = (float) ($ligne['valeur_sortie'] ?? 0);
                $prixParCode[$ligne['code_article'] ?? ''] = (float) ($ligne['prix_unitaire'] ?? 0);

                if ($estLessiviel($ligne['categorie'] ?? '')) {
                    $stockInitialLessiviels += $valeurInitiale;
                    $achatsLessiviels += $valeurEntree;
                    $consoLessiviels += $valeurSortie;
                } else {
                    $stockInitialFood += $valeurInitiale;
                    $achatsFood += $valeurEntree;
                    $consoFood += $valeurSortie;
                }
            }

            // Ajuster l'arrondi pour que les totaux FOOD + LESSIVIEL soient identiques
            // aux totaux officiels du Rapport de stock (calculés sans arrondi intermédiaire).
            $statsRapport = $stockPayload['data']['statistiques'] ?? [];
            $stockInitialFood += (float) ($statsRapport['total_valeur_initiale'] ?? 0) - ($stockInitialFood + $stockInitialLessiviels);
            $achatsFood += (float) ($statsRapport['total_valeur_entree'] ?? 0) - ($achatsFood + $achatsLessiviels);
            $consoFood += (float) ($statsRapport['total_valeur_sortie'] ?? 0) - ($consoFood + $consoLessiviels);

            // ===== Ventilation de la consommation (sorties) : aérienne / non aérienne =====
            $consoAerienne = 0;
            $consoNonAerienne = 0;
            $dateDebut = $request->input('date_debut', now()->startOfMonth()->toDateString());
            $dateFin = $request->input('date_fin', now()->toDateString());
            $debutPeriode = Carbon::parse($dateDebut)->startOfDay();
            $finPeriode = Carbon::parse($dateFin)->endOfDay();

            $sorties = MouvementStock::with(['lot.produit', 'partenaire'])
                ->where('id_type_mouvement', 2)
                ->where('statut_validation', 'VALIDÉ')
                ->whereBetween('date_mouvement', [$debutPeriode, $finPeriode])
                ->get();

            foreach ($sorties as $mvt) {
                $lot = $mvt->lot;
                $produit = $lot->produit ?? null;
                $codeArticle = $produit->code_article ?? '';
                $prix = $prixParCode[$codeArticle] ?? (float) ($lot->prix_achat_ht_unitaire ?? 0);
                $valeur = (float) $mvt->quantite * $prix;
                $typeClient = optional($mvt->partenaire)->type_client;
                if (in_array($typeClient, ['aerien', 'both'])) {
                    $consoAerienne += $valeur;
                } else {
                    $consoNonAerienne += $valeur;
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'stock_initial' => round($stockInitialFood, 3),
                    'achats_food' => round($achatsFood, 3),
                    'stock_initial_lessiviels' => round($stockInitialLessiviels, 3),
                    'achats_lessiviels' => round($achatsLessiviels, 3),
                    'conso_food' => round($consoFood, 3),
                    'conso_lessiviels' => round($consoLessiviels, 3),
                    'conso_aerienne' => round($consoAerienne, 3),
                    'conso_non_aerienne' => round($consoNonAerienne, 3),
                ],
                'message' => 'Calcul de variation stock effectué'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du calcul',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 1. Rapport Bon de Commande
     */
    public function bonCommande(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');
            $magasinId = $request->input('magasin_id');
            $statut = $request->input('statut');
            $fournisseur = $request->input('fournisseur');

            $query = BonCommande::with(['partenaire', 'magasinDestination', 'lignes.produit'])
                ->where('statut_validation', '!=', 'REJETÉ');

            if ($dateDebut) {
                $query->whereDate('date_commande', '>=', $dateDebut);
            }
            if ($dateFin) {
                $query->whereDate('date_commande', '<=', $dateFin);
            }
            if ($magasinId) {
                $query->where('id_magasin_destination', $magasinId);
            }
            if ($statut) {
                $query->where('statut', $statut);
            }
            if ($fournisseur) {
                $query->whereHas('partenaire', function ($q) use ($fournisseur) {
                    $q->where('nom', 'LIKE', "%{$fournisseur}%");
                });
            }

            $data = $query->orderBy('date_commande', 'desc')->get();

            // Montant basé sur les prix de réception (mouvement_stock + lot).
            // Si aucune réception liée au n° de bon (données importées), on retombe
            // sur la quantité reçue × prix unitaire de la ligne.
            $totalCommande = 0;
            $totalLignes = 0;
            foreach ($data as $bon) {
                $totalLignes += $bon->lignes->count();
                $montantRecu = 0;
                foreach ($bon->lignes as $ligne) {
                    $mouvements = MouvementStock::where('reference_document', $bon->numero_commande)
                        ->where('id_type_mouvement', 1)
                        ->where('statut_validation', 'VALIDÉ')
                        ->whereHas('lot', fn($q) => $q->where('id_produit', $ligne->id_produit))
                        ->with('lot')
                        ->get();
                    if ($mouvements->isNotEmpty()) {
                        foreach ($mouvements as $m) {
                            $montantRecu += $m->quantite * (float) ($m->lot->prix_achat_ht_unitaire ?? $ligne->prix_unitaire_ht);
                        }
                    } else {
                        $montantRecu += (float) $ligne->quantite_recue * (float) ($ligne->prix_unitaire_ht ?? 0);
                    }
                }
                $bon->montant_recu = round($montantRecu, 3);
                $totalCommande += $montantRecu;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'bons_commande' => $data,
                    'statistiques' => [
                        'total_bons' => $data->count(),
                        'total_lignes' => $totalLignes,
                        'total_montant_ht' => $totalCommande,
                    ]
                ],
                'message' => 'Rapport bon de commande récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 1bis. Export CSV Bon de Commande
     */
    public function exportBonCommandeCsv(Request $request)
    {
        $payload = $this->bonCommande($request)->getData(true);
        return $this->csvResponse('rapport-bon-commande', [
            'N° commande', 'Date', 'Fournisseur', 'Magasin', 'Nb lignes', 'Montant HT',
        ], array_map(static function ($b) {
            return [
                $b['numero_commande'],
                $b['date_commande'] ? date('d/m/Y', strtotime($b['date_commande'])) : '-',
                $b['partenaire']['nom'] ?? '-',
                $b['magasin_destination']['nom'] ?? '-',
                is_array($b['lignes']) ? count($b['lignes']) : 0,
                $b['montant_recu'] ?? ($b['montant_total_ht'] ?? 0),
            ];
        }, $payload['data']['bons_commande'] ?? []));
    }

    /**
     * 2. Rapport Bon de Livraison
     */
    public function bonLivraison(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');
            $magasinId = $request->input('magasin_id');
            $fournisseur = $request->input('fournisseur');

            $query = BonCommande::with(['partenaire', 'magasinDestination', 'lignes.produit'])
                ->whereIn('statut', ['REÇU', 'REÇU PARTIELLEMENT'])
                ->where('statut_validation', '!=', 'REJETÉ');

            if ($dateDebut) {
                $query->whereDate('date_commande', '>=', $dateDebut);
            }
            if ($dateFin) {
                $query->whereDate('date_commande', '<=', $dateFin);
            }
            if ($magasinId) {
                $query->where('id_magasin_destination', $magasinId);
            }
            if ($fournisseur) {
                $query->whereHas('partenaire', function ($q) use ($fournisseur) {
                    $q->where('nom', 'LIKE', "%{$fournisseur}%");
                });
            }

            $data = $query->orderBy('date_commande', 'desc')->get();

            $totalRecu = 0;
            foreach ($data as $bon) {
                $totalRecu += $bon->lignes->sum('quantite_recue');
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'bons_livraison' => $data,
                    'statistiques' => [
                        'total_bons' => $data->count(),
                        'total_quantite_recue' => $totalRecu,
                    ]
                ],
                'message' => 'Rapport bon de livraison récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 3. Rapport Stock
     */
    /**
     * Prix unitaire historique d'un produit à la fin d'une période :
     * 1) prix moyen pondéré des lots encore en stock à cette date (prix du lot figé à la réception),
     * 2) sinon dernier prix d'historique dont la date d'application <= date de fin,
     * 3) sinon premier prix de lot existant à cette date.
     *
     * @param  \Illuminate\Support\Collection  $lots
     * @param  array<int, float>  $stockLotDateFin
     * @return array{prix: float, devise: string}
     */
    private function getPrixUnitaireHistorique(Produit $produit, Carbon $finPeriode, $lots, array $stockLotDateFin): array
    {
        $quantite = 0.0;
        $valeur = 0.0;
        $devise = null;

        foreach ($lots as $lot) {
            if ((int) $lot->id_produit !== (int) $produit->id) {
                continue;
            }
            $stock = (float) ($stockLotDateFin[$lot->id] ?? 0);
            $prix = (float) ($lot->prix_achat_ht_unitaire ?? 0);
            if ($stock > 0 && $prix > 0) {
                $quantite += $stock;
                $valeur += $stock * $prix;
                if (!$devise && $lot->devise) {
                    $devise = $lot->devise->code;
                }
            }
        }

        if ($quantite > 0 && $valeur > 0) {
            return [
                'prix' => round($valeur / $quantite, 3),
                'devise' => $devise ?: 'USD',
            ];
        }

        // Aucun lot en stock à la date de fin : dernier prix d'achat connu à cette date
        $dernierPrix = $produit->historiquePrix()
            ->with('devise')
            ->whereNotNull('prix_achat_ht')
            ->where('prix_achat_ht', '>', 0)
            ->whereDate('date_application', '<=', $finPeriode->toDateString())
            ->orderByDesc('date_application')
            ->orderByDesc('id')
            ->first();

        if ($dernierPrix) {
            return [
                'prix' => round((float) $dernierPrix->prix_achat_ht, 3),
                'devise' => $dernierPrix->devise->code ?? 'USD',
            ];
        }

        // Dernier repli : un lot existant à cette date avec un prix renseigné
        $lotFallback = Lot::with('devise')
            ->where('id_produit', $produit->id)
            ->where('created_at', '<=', $finPeriode)
            ->where('prix_achat_ht_unitaire', '>', 0)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($lotFallback) {
            return [
                'prix' => round((float) $lotFallback->prix_achat_ht_unitaire, 3),
                'devise' => $lotFallback->devise->code ?? 'USD',
            ];
        }

        return ['prix' => 0.0, 'devise' => 'USD'];
    }

    public function rapportStock(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut', now()->startOfMonth()->toDateString());
            $dateFin = $request->input('date_fin', now()->toDateString());
            $magasinId = $request->input('magasin_id');
            $categorieId = $request->input('categorie_id');

            // Bornes complètes de la période (inclure toute la journée de dateFin)
            $debutPeriode = Carbon::parse($dateDebut)->startOfDay();
            $finPeriode = Carbon::parse($dateFin)->endOfDay();

            // Lots validés (tous, même à 0 aujourd'hui : ils peuvent avoir eu du stock à dateFin).
            // On reconstruit le stock À LA DATE DE FIN de période (et non le stock actuel) :
            //   stock à dateFin = quantite_disponible actuelle + sorties après dateFin − entrées après dateFin
            $lotQuery = Lot::with(['produit.unite', 'produit.categorie', 'devise'])
                ->where('statut_validation', 'VALIDÉ')
                ->where('created_at', '<=', $finPeriode)
                ->where(function ($q) use ($finPeriode) {
                    $q->whereNull('date_peremption')
                      ->orWhere('date_peremption', '>=', $finPeriode->toDateString());
                });

            if ($magasinId) {
                $lotQuery->where('id_magasin', $magasinId);
            }
            if ($categorieId) {
                $lotQuery->whereHas('produit', function($q) use ($categorieId) {
                    $q->where('id_categorie', $categorieId);
                });
            }

            $lots = $lotQuery->get();

            // Mouvements validés postérieurs à la période (pour annuler leur impact dans le stock actuel)
            $lotIds = $lots->pluck('id')->all();
            $ajustementsApres = collect();
            if (!empty($lotIds)) {
                $ajustementsApres = DB::table('mouvement_stock')
                    ->join('type_mouvement', 'mouvement_stock.id_type_mouvement', '=', 'type_mouvement.id')
                    ->where('mouvement_stock.statut_validation', 'VALIDÉ')
                    ->whereNull('mouvement_stock.deleted_at')
                    ->where('mouvement_stock.date_mouvement', '>', $finPeriode)
                    ->whereIn('mouvement_stock.id_lot', $lotIds)
                    ->selectRaw(
                        'mouvement_stock.id_lot, ' .
                        'SUM(CASE WHEN type_mouvement.sens = 1 THEN mouvement_stock.quantite ELSE 0 END) as entrees_apres, ' .
                        'SUM(CASE WHEN type_mouvement.sens = -1 THEN mouvement_stock.quantite ELSE 0 END) as sorties_apres'
                    )
                    ->groupBy('mouvement_stock.id_lot')
                    ->get()
                    ->keyBy('id_lot');
            }

            // Stock de chaque lot à la date de fin de période
            // + valeur exacte du stock final (quantité × prix réel du lot)
            $stockLotDateFin = [];
            $valeurFinaleParProduit = [];
            foreach ($lots as $lot) {
                $aj = $ajustementsApres[$lot->id] ?? null;
                $dispo = (float) $lot->quantite_disponible
                    + (float) ($aj->sorties_apres ?? 0)
                    - (float) ($aj->entrees_apres ?? 0);
                $stockLotDateFin[$lot->id] = max(0, $dispo);
                $valeurFinaleParProduit[$lot->id_produit] =
                    ($valeurFinaleParProduit[$lot->id_produit] ?? 0)
                    + $stockLotDateFin[$lot->id] * (float) ($lot->prix_achat_ht_unitaire ?? 0);
            }

            // Mouvements validés de la période
            $mouvementQuery = MouvementStock::with(['lot.produit', 'typeMouvement'])
                ->whereBetween('date_mouvement', [$debutPeriode, $finPeriode])
                ->where('statut_validation', 'VALIDÉ');

            if ($magasinId) {
                $mouvementQuery->whereHas('lot', function($q) use ($magasinId) {
                    $q->where('id_magasin', $magasinId);
                });
            }
            if ($categorieId) {
                $mouvementQuery->whereHas('lot.produit', function($q) use ($categorieId) {
                    $q->where('id_categorie', $categorieId);
                });
            }

            $mouvements = $mouvementQuery->get();

            // Entrées / sorties par produit sur la période (quantités et valeurs réelles au prix du lot)
            $entreesParProduit = [];
            $sortiesParProduit = [];
            $valeurEntreesParProduit = [];
            $valeurSortiesParProduit = [];
            foreach ($mouvements as $mvt) {
                $produitId = $mvt->lot->id_produit;
                $valeurMvt = (float) $mvt->quantite * (float) ($mvt->lot->prix_achat_ht_unitaire ?? 0);
                if ($mvt->typeMouvement && $mvt->typeMouvement->sens === 1) {
                    $entreesParProduit[$produitId] = ($entreesParProduit[$produitId] ?? 0) + $mvt->quantite;
                    $valeurEntreesParProduit[$produitId] = ($valeurEntreesParProduit[$produitId] ?? 0) + $valeurMvt;
                } else {
                    $sortiesParProduit[$produitId] = ($sortiesParProduit[$produitId] ?? 0) + $mvt->quantite;
                    $valeurSortiesParProduit[$produitId] = ($valeurSortiesParProduit[$produitId] ?? 0) + $valeurMvt;
                }
            }

            // Produits concernés : ceux en stock à la date de fin + ceux ayant des mouvements dans la période
            $produitIds = [];
            foreach ($lots as $lot) {
                if (($stockLotDateFin[$lot->id] ?? 0) > 0) {
                    $produitIds[$lot->id_produit] = true;
                }
            }
            foreach (array_merge(array_keys($entreesParProduit), array_keys($sortiesParProduit)) as $id) {
                $produitIds[$id] = true;
            }

            $produits = Produit::with(['unite', 'categorie'])
                ->whereIn('id', array_keys($produitIds))
                ->get();

            $lignes = [];
            $totalValeurInitiale = 0;
            $totalValeurEntrees = 0;
            $totalValeurSorties = 0;
            $totalValeurFinale = 0;
            $totalQteInitiale = 0;
            $totalQteEntrees = 0;
            $totalQteSorties = 0;
            $totalQteFinale = 0;

            $n = 0;
            foreach ($produits as $produit) {
                // Stock final = stock du produit À LA FIN DE LA PÉRIODE (reconstruit lot par lot)
                $qteFinale = 0;
                foreach ($lots as $lot) {
                    if ($lot->id_produit === $produit->id) {
                        $qteFinale += $stockLotDateFin[$lot->id] ?? 0;
                    }
                }

                $entrees = $entreesParProduit[$produit->id] ?? 0;
                $sorties = $sortiesParProduit[$produit->id] ?? 0;

                // Stock initial reconstitué : final - entrées + sorties
                $qteInitiale = $qteFinale - $entrees + $sorties;

                // Valeurs exactes aux prix réels des lots :
                // final = somme(lot × prix), entrées/sorties = mouvements × prix du lot,
                // initial = final - entrées + sorties (cohérent avec le mois précédent).
                $valeurFinale = (float) ($valeurFinaleParProduit[$produit->id] ?? 0);
                $valeurEntree = (float) ($valeurEntreesParProduit[$produit->id] ?? 0);
                $valeurSortie = (float) ($valeurSortiesParProduit[$produit->id] ?? 0);
                $valeurInitiale = $valeurFinale - $valeurEntree + $valeurSortie;

                // Prix unitaire affiché : prix moyen pondéré du stock final (ou historique si stock nul)
                $prixHistorique = $this->getPrixUnitaireHistorique($produit, $finPeriode, $lots, $stockLotDateFin);
                $prixUnitaire = $qteFinale > 0 ? $valeurFinale / $qteFinale : $prixHistorique['prix'];
                $devise = $prixHistorique['devise'];

                $n++;
                $lignes[] = [
                    'numero' => $n,
                    'designation' => $produit->nom,
                    'categorie' => $produit->categorie->nom ?? '',
                    'code_article' => $produit->code_article,
                    'unite' => $produit->unite->symbole ?? '-',
                    'prix_unitaire' => round($prixUnitaire, 3),
                    'devise' => $devise,
                    'qte_initiale' => round($qteInitiale, 2),
                    'valeur_initiale' => round($valeurInitiale, 3),
                    'qte_entree' => round($entrees, 2),
                    'valeur_entree' => round($valeurEntree, 3),
                    'qte_sortie' => round($sorties, 2),
                    'valeur_sortie' => round($valeurSortie, 3),
                    'qte_finale' => round($qteFinale, 2),
                    'valeur_finale' => round($valeurFinale, 3),
                ];

                $totalQteInitiale += $qteInitiale;
                $totalQteEntrees += $entrees;
                $totalQteSorties += $sorties;
                $totalQteFinale += $qteFinale;
                $totalValeurInitiale += $valeurInitiale;
                $totalValeurEntrees += $valeurEntree;
                $totalValeurSorties += $valeurSortie;
                $totalValeurFinale += $valeurFinale;
            }

            $this->trierAlphabetique($lignes, 'designation');
            // Renumérotation après tri
            foreach ($lignes as $i => &$ligne) {
                $ligne['numero'] = $i + 1;
            }
            unset($ligne);

            return response()->json([
                'success' => true,
                'data' => [
                    'lignes' => $lignes,
                    'periode' => [
                        'debut' => $dateDebut,
                        'fin' => $dateFin,
                    ],
                    'statistiques' => [
                        'total_produits' => count($lignes),
                        'total_qte_initiale' => round($totalQteInitiale, 2),
                        'total_qte_entree' => round($totalQteEntrees, 2),
                        'total_qte_sortie' => round($totalQteSorties, 2),
                        'total_qte_finale' => round($totalQteFinale, 2),
                        'total_valeur_initiale' => round($totalValeurInitiale, 3),
                        'total_valeur_entree' => round($totalValeurEntrees, 3),
                        'total_valeur_sortie' => round($totalValeurSorties, 3),
                        'total_valeur_finale' => round($totalValeurFinale, 3),
                    ]
                ],
                'message' => 'Rapport stock récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function exportStockCsv(Request $request)
    {
        $payload = $this->rapportStock($request)->getData(true);
        return $this->csvResponse('rapport-stock', [
            'N°', 'Désignation', 'Code article', 'Unité', 'Prix unitaire', 'Devise',
            'Qté initiale', 'Valeur initiale', 'Qté entrée', 'Valeur entrée',
            'Qté sortie', 'Valeur sortie', 'Qté finale', 'Valeur finale',
        ], array_map(static fn ($l) => [
            $l['numero'], $l['designation'], $l['code_article'], $l['unite'], $l['prix_unitaire'], $l['devise'],
            $l['qte_initiale'], $l['valeur_initiale'], $l['qte_entree'], $l['valeur_entree'],
            $l['qte_sortie'], $l['valeur_sortie'], $l['qte_finale'], $l['valeur_finale'],
        ], $payload['data']['lignes'] ?? []));
    }

    /**
     * 3bis. Rapport Stock logique/physique
     */
    public function rapportStockPhysiqueLogique(Request $request)
    {
        try {
            $magasinId = $request->input('magasin_id');
            $categorieId = $request->input('categorie_id');

            // Stock logique = somme des quantités disponibles des lots validés
            $lotQuery = Lot::with(['produit.unite', 'produit.categorie', 'devise'])
                ->where('quantite_disponible', '>', 0)
                ->where('statut_validation', 'VALIDÉ');

            if ($magasinId) {
                $lotQuery->where('id_magasin', $magasinId);
            }
            if ($categorieId) {
                $lotQuery->whereHas('produit', function($q) use ($categorieId) {
                    $q->where('id_categorie', $categorieId);
                });
            }

            $lots = $lotQuery->get();

            // Stock logique par produit (quantité + valeur exacte au prix du lot)
            $qteLogiqueParProduit = [];
            $valeurLogiqueParProduit = [];
            foreach ($lots as $lot) {
                $qteLogiqueParProduit[$lot->id_produit] = ($qteLogiqueParProduit[$lot->id_produit] ?? 0) + (float) $lot->quantite_disponible;
                $valeurLogiqueParProduit[$lot->id_produit] = ($valeurLogiqueParProduit[$lot->id_produit] ?? 0)
                    + (float) $lot->quantite_disponible * (float) ($lot->prix_achat_ht_unitaire ?? 0);
            }

            // Saisies inventaire physiques (les plus récentes par produit)
            $inventaires = Inventaire::with('produit')
                ->orderBy('date_saisie', 'desc')
                ->get()
                ->groupBy('id_produit')
                ->map(function($group) {
                    return $group->first();
                });

            // Produits concernés : en stock logique + inventoriés
            $produitIds = array_keys($qteLogiqueParProduit);
            foreach ($inventaires as $inv) {
                $produitIds[$inv->id_produit] = $inv->id_produit;
            }
            $produitIds = array_values($produitIds);

            if (empty($produitIds)) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'lignes' => [],
                        'statistiques' => [
                            'total_produits' => 0,
                            'total_qte_logique' => 0,
                            'total_valeur_logique' => 0,
                            'total_qte_physique' => 0,
                            'total_valeur_physique' => 0,
                            'total_ecart' => 0,
                            'total_valeur_ecart' => 0,
                        ],
                    ],
                    'message' => 'Rapport stock logique/physique récupéré avec succès'
                ]);
            }

            $produits = Produit::with(['unite', 'categorie'])
                ->whereIn('id', $produitIds)
                ->get();

            $lignes = [];
            $totalQteLogique = 0;
            $totalValeurLogique = 0;
            $totalQtePhysique = 0;
            $totalValeurPhysique = 0;
            $totalEcart = 0;
            $totalValeurEcart = 0;

            $n = 0;
            foreach ($produits as $produit) {
                $qteLogique = $qteLogiqueParProduit[$produit->id] ?? 0;
                $inventaire = $inventaires->get($produit->id);

                // Qté physique : saisie inventaire, sinon = stock logique (écart 0)
                $qtePhysique = $inventaire ? (float) $inventaire->stock_physique_compte : $qteLogique;
                $ecart = $qtePhysique - $qteLogique;

                // Valeur logique exacte au prix des lots ; prix moyen pondéré pour la valorisation physique
                $valeurLogique = (float) ($valeurLogiqueParProduit[$produit->id] ?? 0);
                $prixUnitaire = $qteLogique > 0 ? $valeurLogique / $qteLogique : 0;
                $devise = 'USD';
                if ($prixUnitaire <= 0) {
                    $dernierPrix = $produit->getDernierPrixAchat();
                    if ($dernierPrix) {
                        $prixUnitaire = (float) ($dernierPrix->prix_achat_ht ?? 0);
                        if ($dernierPrix->devise) {
                            $devise = $dernierPrix->devise->code;
                        }
                    }
                } else {
                    foreach ($lots as $lot) {
                        if ($lot->id_produit === $produit->id && $lot->devise) {
                            $devise = $lot->devise->code;
                            break;
                        }
                    }
                }
                $valeurPhysique = $qtePhysique * $prixUnitaire;

                $n++;
                $lignes[] = [
                    'numero' => $n,
                    'designation' => $produit->nom,
                    'categorie' => $produit->categorie->nom ?? '',
                    'code_article' => $produit->code_article,
                    'unite' => $produit->unite->symbole ?? '-',
                    'prix_unitaire' => round($prixUnitaire, 3),
                    'devise' => $devise,
                    'qte_logique' => round($qteLogique, 2),
                    'valeur_logique' => round($valeurLogique, 3),
                    'qte_physique' => round($qtePhysique, 2),
                    'valeur_physique' => round($valeurPhysique, 3),
                    'ecart' => round($ecart, 2),
                    'valeur_ecart' => round($ecart * $prixUnitaire, 3),
                ];

                $totalQteLogique += $qteLogique;
                $totalValeurLogique += $valeurLogique;
                $totalQtePhysique += $qtePhysique;
                $totalValeurPhysique += $valeurPhysique;
                $totalEcart += $ecart;
                $totalValeurEcart += $ecart * $prixUnitaire;
            }

            $this->trierAlphabetique($lignes, 'designation');
            foreach ($lignes as $i => &$ligne) {
                $ligne['numero'] = $i + 1;
            }
            unset($ligne);

            return response()->json([
                'success' => true,
                'data' => [
                    'lignes' => $lignes,
                    'statistiques' => [
                        'total_produits' => count($lignes),
                        'total_qte_logique' => round($totalQteLogique, 2),
                        'total_valeur_logique' => round($totalValeurLogique, 3),
                        'total_qte_physique' => round($totalQtePhysique, 2),
                        'total_valeur_physique' => round($totalValeurPhysique, 3),
                        'total_ecart' => round($totalEcart, 2),
                        'total_valeur_ecart' => round($totalValeurEcart, 3),
                    ],
                ],
                'message' => 'Rapport stock logique/physique récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 4. Variation Stock
     */
    public function variationStock(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut', now()->startOfMonth());
            $dateFin = $request->input('date_fin', now());
            $produitId = $request->input('produit_id');
            $magasinId = $request->input('magasin_id');

            $query = MouvementStock::with(['lot.produit', 'typeMouvement', 'lot.magasin'])
                ->whereBetween('date_mouvement', [$dateDebut, $dateFin])
                ->where('statut_validation', 'VALIDÉ');

            if ($produitId) {
                $query->whereHas('lot.produit', function($q) use ($produitId) {
                    $q->where('id', $produitId);
                });
            }
            if ($magasinId) {
                $query->whereHas('lot', function($q) use ($magasinId) {
                    $q->where('id_magasin', $magasinId);
                });
            }

            $mouvements = $query->orderBy('date_mouvement')->get();

            // Calcul des entrées et sorties
            $entrees = 0;
            $sorties = 0;
            foreach ($mouvements as $mvt) {
                if ($mvt->typeMouvement->sens === 1) {
                    $entrees += $mvt->quantite;
                } else {
                    $sorties += $mvt->quantite;
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'mouvements' => $mouvements,
                    'statistiques' => [
                        'total_mouvements' => $mouvements->count(),
                        'total_entrees' => $entrees,
                        'total_sorties' => $sorties,
                        'variation' => $entrees - $sorties,
                        'periode' => [
                            'debut' => $dateDebut,
                            'fin' => $dateFin,
                        ]
                    ]
                ],
                'message' => 'Rapport variation stock récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 2bis. Export CSV Bon de Livraison
     */
    public function exportBonLivraisonCsv(Request $request)
    {
        $payload = $this->bonLivraison($request)->getData(true);
        return $this->csvResponse('rapport-bon-livraison', [
            'N° commande', 'Date', 'Fournisseur', 'Magasin', 'Qté reçue',
        ], array_map(static function ($b) {
            return [
                $b['numero_commande'],
                $b['date_commande'] ? date('d/m/Y', strtotime($b['date_commande'])) : '-',
                $b['partenaire']['nom'] ?? '-',
                $b['magasin_destination']['nom'] ?? '-',
                is_array($b['lignes']) ? array_sum(array_map(fn($l) => (float)($l['quantite_recue'] ?? 0), $b['lignes'])) : 0,
            ];
        }, $payload['data']['bons_livraison'] ?? []));
    }

    /**
     * 3. Rapport Client
     */
    public function rapportClient(Request $request)
    {
        try {
            $clientId = $request->input('client_id');
            $clientTerm = $request->input('client');
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');

            $query = MouvementStock::with([
                'lot.produit.unite',
                'lot.produit.categorie',
                'lot.devise',
                'partenaire',
            ])
                ->where('id_type_mouvement', 2) // Sortie consommation
                ->whereIn('statut_validation', ['VALIDÉ', 'REJETÉ'])
                ->whereNotNull('id_partenaire');

            if ($dateDebut) {
                $query->whereDate('date_mouvement', '>=', $dateDebut);
            }
            if ($dateFin) {
                $query->whereDate('date_mouvement', '<=', $dateFin);
            }
            if ($clientId) {
                $query->where('id_partenaire', $clientId);
            } elseif ($clientTerm) {
                $query->whereHas('partenaire', function($q) use ($clientTerm) {
                    $q->where('nom', 'LIKE', "%{$clientTerm}%")
                      ->orWhere('code_iata', 'LIKE', "%{$clientTerm}%")
                      ->orWhere('email', 'LIKE', "%{$clientTerm}%");
                });
            }

            $sorties = $query->orderBy('date_mouvement', 'asc')->get();

            $lignes = [];
            $numero = 0;
            $totalLignes = 0;
            $totalQuantite = 0;
            $totalValeur = 0;
            $totalRejets = 0;
            $totalQuantiteRejets = 0;
            $totalValeurRejets = 0;

            foreach ($sorties as $sortie) {
                $produit = $sortie->lot->produit;
                if (!$produit) {
                    continue;
                }
                $numero++;
                $prix = (float) ($sortie->lot->prix_achat_ht_unitaire ?? 0);
                $valeur = $sortie->quantite * $prix;
                $estRejet = $sortie->statut_validation === 'REJETÉ';
                if ($estRejet) {
                    // Les rejets sont affichés pour la traçabilité mais exclus des totaux
                    $totalRejets++;
                    $totalQuantiteRejets += $sortie->quantite;
                    $totalValeurRejets += $valeur;
                } else {
                    $totalLignes++;
                    $totalQuantite += $sortie->quantite;
                    $totalValeur += $valeur;
                }

                $lignes[] = [
                    'id' => $sortie->id,
                    'numero' => $numero,
                    'id_client' => $sortie->id_partenaire,
                    'client' => optional($sortie->partenaire)->nom,
                    'numero_commande' => $sortie->reference_document,
                    'date_commande' => $sortie->date_mouvement,
                    'designation' => $produit->nom,
                    'categorie' => optional($produit->categorie)->nom ?? '',
                    'article' => $produit->code_article,
                    'unite' => optional($produit->unite)->nom,
                    'prix_unitaire' => $prix,
                    'devise' => optional($sortie->lot->devise)->code,
                    'quantite' => (float) $sortie->quantite,
                    'valeur' => $valeur,
                    'statut' => $sortie->statut_validation,
                ];
            }

            $this->trierAlphabetique($lignes, 'designation');

            // Renumérotation après tri
            foreach ($lignes as $i => &$ligne) {
                $ligne['numero'] = $i + 1;
            }
            unset($ligne);

            return response()->json([
                'success' => true,
                'data' => [
                    'lignes' => $lignes,
                    'statistiques' => [
                        'total_lignes' => $totalLignes,
                        'total_quantite' => $totalQuantite,
                        'total_valeur' => $totalValeur,
                        'total_rejets' => $totalRejets,
                        'total_quantite_rejets' => $totalQuantiteRejets,
                        'total_valeur_rejets' => $totalValeurRejets,
                    ],
                ],
                'message' => 'Rapport client récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function exportClientCsv(Request $request)
    {
        $payload = $this->rapportClient($request)->getData(true);
        return $this->csvResponse('rapport-clients', [
            'N°', 'Client', 'Référence', 'Date', 'Désignation', 'Article', 'Unité',
            'Prix unitaire', 'Devise', 'Quantité', 'Valeur', 'Statut',
        ], array_map(static fn ($l) => [
            $l['numero'], $l['client'], $l['numero_commande'], $l['date_commande'], $l['designation'],
            $l['article'], $l['unite'], $l['prix_unitaire'], $l['devise'], $l['quantite'], $l['valeur'], $l['statut'],
        ], $payload['data']['lignes'] ?? []));
    }

    /**
     * 6. Rapport Sortie
     */
    public function rapportSortie(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');
            $magasinId = $request->input('magasin_id');
            $localTerm = $request->input('local');
            $clientTerm = $request->input('client');
            $clientId = $request->input('client_id');
            $departementId = $request->input('departement_id');

            $query = MouvementStock::with([
                'lot.produit.unite',
                'lot.produit.categorie',
                'lot.magasin',
                'lot.devise',
                'typeMouvement',
                'partenaire',
                'departement',
            ])
                ->where('id_type_mouvement', 2) // Sortie consommation
                ->whereIn('statut_validation', ['VALIDÉ', 'REJETÉ']);

            if ($dateDebut) {
                $query->whereDate('date_mouvement', '>=', $dateDebut);
            }
            if ($dateFin) {
                $query->whereDate('date_mouvement', '<=', $dateFin);
            }
            if ($clientId) {
                $query->where('id_partenaire', $clientId);
            } elseif ($clientTerm) {
                $query->whereHas('partenaire', function($q) use ($clientTerm) {
                    $q->where('nom', 'LIKE', "%{$clientTerm}%")
                      ->orWhere('code_iata', 'LIKE', "%{$clientTerm}%");
                });
            }
            if ($departementId) {
                $query->where('id_departement', $departementId);
            }
            if ($magasinId) {
                $query->whereHas('lot', function($q) use ($magasinId) {
                    $q->where('id_magasin', $magasinId);
                });
            } elseif ($localTerm) {
                $query->whereHas('lot.magasin', function($q) use ($localTerm) {
                    $q->where('nom', 'LIKE', "%{$localTerm}%")
                      ->orWhere('code', 'LIKE', "%{$localTerm}%");
                });
            }

            $sorties = $query->orderBy('date_mouvement', 'asc')->get();

            $lignes = [];
            $numero = 0;
            $totalLignes = 0;
            $totalQuantite = 0;
            $totalValeur = 0;
            $totalRejets = 0;
            $totalQuantiteRejets = 0;
            $totalValeurRejets = 0;

            foreach ($sorties as $sortie) {
                $produit = $sortie->lot->produit;
                if (!$produit) {
                    continue;
                }
                $numero++;
                $prix = (float) ($sortie->lot->prix_achat_ht_unitaire ?? 0);
                $valeur = $sortie->quantite * $prix;
                $estRejet = $sortie->statut_validation === 'REJETÉ';
                if ($estRejet) {
                    $totalRejets++;
                    $totalQuantiteRejets += $sortie->quantite;
                    $totalValeurRejets += $valeur;
                } else {
                    $totalLignes++;
                    $totalQuantite += $sortie->quantite;
                    $totalValeur += $valeur;
                }

                $lignes[] = [
                    'id' => $sortie->id,
                    'numero' => $numero,
                    'date' => $sortie->date_mouvement,
                    'article' => $produit->nom,
                    'categorie' => optional($produit->categorie)->nom ?? '',
                    'code_article' => $produit->code_article,
                    'unite' => optional($produit->unite)->nom,
                    'prix_unitaire' => $prix,
                    'devise' => optional($sortie->lot->devise)->code,
                    'quantite' => (float) $sortie->quantite,
                    'valeur' => $valeur,
                    'local' => optional($sortie->lot->magasin)->nom,
                    'id_client' => $sortie->id_partenaire,
                    'client' => optional($sortie->partenaire)->nom,
                    'id_departement' => $sortie->id_departement,
                    'departement' => optional($sortie->departement)->nom,
                    'numero_lot' => $sortie->lot->numero_lot,
                    'statut' => $sortie->statut_validation,
                ];
            }

            $this->trierAlphabetique($lignes, 'article');

            // Renumérotation après tri
            foreach ($lignes as $i => &$ligne) {
                $ligne['numero'] = $i + 1;
            }
            unset($ligne);

            return response()->json([
                'success' => true,
                'data' => [
                    'lignes' => $lignes,
                    'statistiques' => [
                        'total_lignes' => $totalLignes,
                        'total_quantite' => $totalQuantite,
                        'total_valeur' => $totalValeur,
                        'total_rejets' => $totalRejets,
                        'total_quantite_rejets' => $totalQuantiteRejets,
                        'total_valeur_rejets' => $totalValeurRejets,
                    ],
                ],
                'message' => 'Rapport sortie récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function exportSortieCsv(Request $request)
    {
        $payload = $this->rapportSortie($request)->getData(true);
        return $this->csvResponse('rapport-sorties', [
            'N°', 'Date', 'Article', 'Code article', 'Unité', 'Prix unitaire', 'Devise',
            'Quantité', 'Valeur', 'Magasin', 'Client', 'N° lot', 'Statut',
        ], array_map(static fn ($l) => [
            $l['numero'], $l['date'], $l['article'], $l['code_article'], $l['unite'], $l['prix_unitaire'],
            $l['devise'], $l['quantite'], $l['valeur'], $l['local'], $l['client'], $l['numero_lot'], $l['statut'],
        ], $payload['data']['lignes'] ?? []));
    }

    /**
     * 7. Rapport Sortie Full
     */
    public function rapportSortieFull(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut', now()->startOfMonth());
            $dateFin = $request->input('date_fin', now());
            $magasinId = $request->input('magasin_id');

            $query = MouvementStock::with([
                'lot.produit',
                'lot.magasin',
                'typeMouvement',
                'utilisateur',
                'validePar'
            ])->where('id_type_mouvement', 2)
                ->where('statut_validation', 'VALIDÉ')
                ->whereBetween('date_mouvement', [$dateDebut, $dateFin]);

            if ($magasinId) {
                $query->whereHas('lot', function($q) use ($magasinId) {
                    $q->where('id_magasin', $magasinId);
                });
            }

            $sorties = $query->orderBy('date_mouvement', 'desc')->get();

            // Statistiques détaillées
            $totalParMagasin = [];
            foreach ($sorties as $sortie) {
                $magasin = $sortie->lot->magasin->nom ?? 'Non défini';
                if (!isset($totalParMagasin[$magasin])) {
                    $totalParMagasin[$magasin] = 0;
                }
                $totalParMagasin[$magasin] += $sortie->quantite;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'sorties' => $sorties,
                    'statistiques' => [
                        'total_sorties' => $sorties->count(),
                        'total_quantite' => $sorties->sum('quantite'),
                        'par_magasin' => $totalParMagasin,
                        'moyenne_par_sortie' => $sorties->count() > 0 ? $sorties->sum('quantite') / $sorties->count() : 0,
                    ]
                ],
                'message' => 'Rapport sortie full récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 8. Rapport Achat Full
     */
    public function rapportAchatFull(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');
            $fournisseurTerm = $request->input('fournisseur');
            $fournisseurId = $request->input('fournisseur_id');
            $magasinId = $request->input('magasin_id');

            $query = MouvementStock::with([
                'lot.produit.unite',
                'lot.produit.categorie',
                'lot.magasin',
                'lot.devise',
                'lot.partenaire',
                'typeMouvement',
            ])
                ->where('id_type_mouvement', 1) // Entrée réception
                ->whereIn('statut_validation', ['VALIDÉ', 'REJETÉ']);

            if ($dateDebut) {
                $query->whereDate('date_mouvement', '>=', $dateDebut);
            }
            if ($dateFin) {
                $query->whereDate('date_mouvement', '<=', $dateFin);
            }
            if ($magasinId) {
                $query->whereHas('lot', function($q) use ($magasinId) {
                    $q->where('id_magasin', $magasinId);
                });
            } elseif ($fournisseurId) {
                $query->whereHas('lot.partenaire', function($q) use ($fournisseurId) {
                    $q->where('id', $fournisseurId);
                });
            } elseif ($fournisseurTerm) {
                $query->whereHas('lot.partenaire', function($q) use ($fournisseurTerm) {
                    $q->where('nom', 'LIKE', "%{$fournisseurTerm}%")
                      ->orWhere('code_iata', 'LIKE', "%{$fournisseurTerm}%");
                });
            }

            $entrees = $query->orderBy('date_mouvement', 'asc')->get();

            $lignes = [];
            $numero = 0;
            $totalLignes = 0;
            $totalQuantite = 0;
            $totalValeur = 0;
            $totalRejets = 0;
            $totalQuantiteRejets = 0;
            $totalValeurRejets = 0;
            $fournisseurs = [];

            foreach ($entrees as $entree) {
                $produit = $entree->lot->produit;
                if (!$produit) {
                    continue;
                }
                $numero++;
                $prix = (float) ($entree->lot->prix_achat_ht_unitaire ?? 0);
                $valeur = $entree->quantite * $prix;
                $estRejet = $entree->statut_validation === 'REJETÉ';
                if ($estRejet) {
                    // Les rejets sont affichés pour la traçabilité mais exclus des totaux
                    $totalRejets++;
                    $totalQuantiteRejets += $entree->quantite;
                    $totalValeurRejets += $valeur;
                } else {
                    $totalLignes++;
                    $totalQuantite += $entree->quantite;
                    $totalValeur += $valeur;
                }

                $fournisseur = optional($entree->lot->partenaire)->nom;
                if ($fournisseur && !in_array($fournisseur, $fournisseurs)) {
                    $fournisseurs[] = $fournisseur;
                }

                $lignes[] = [
                    'id' => $entree->id,
                    'numero' => $numero,
                    'date' => $entree->date_mouvement,
                    'fournisseur' => $fournisseur,
                    'article' => $produit->nom,
                    'categorie' => optional($produit->categorie)->nom ?? '',
                    'code_article' => $produit->code_article,
                    'unite' => optional($produit->unite)->nom,
                    'prix_unitaire' => $prix,
                    'devise' => optional($entree->lot->devise)->code,
                    'quantite' => (float) $entree->quantite,
                    'valeur' => $valeur,
                    'numero_lot' => $entree->lot->numero_lot,
                    'numero_commande' => $entree->reference_document,
                    'statut' => $entree->statut_validation,
                ];
            }

            $this->trierAlphabetique($lignes, 'article');

            // Renumérotation après tri
            foreach ($lignes as $i => &$ligne) {
                $ligne['numero'] = $i + 1;
            }
            unset($ligne);

            return response()->json([
                'success' => true,
                'data' => [
                    'lignes' => $lignes,
                    'statistiques' => [
                        'total_lignes' => $totalLignes,
                        'total_quantite' => $totalQuantite,
                        'total_valeur' => $totalValeur,
                        'total_fournisseurs' => count($fournisseurs),
                        'total_rejets' => $totalRejets,
                        'total_quantite_rejets' => $totalQuantiteRejets,
                        'total_valeur_rejets' => $totalValeurRejets,
                    ],
                ],
                'message' => 'Rapport achat récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function rapportMouvementDetail(Request $request, $id)
    {
        try {
            $mouvement = \App\Models\MouvementStock::with([
                'lot.produit.unite',
                'lot.magasin',
                'lot.partenaire',
                'lot.devise',
                'typeMouvement',
                'partenaire',
                'magasin',
                'departement',
                'utilisateur',
                'validePar',
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $mouvement,
                'message' => 'Détail du mouvement récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Mouvement non trouvé'
            ], 404);
        }
    }

    public function exportAchatCsv(Request $request)
    {
        $payload = $this->rapportAchatFull($request)->getData(true);
        return $this->csvResponse('rapport-achats', [
            'N°', 'Date', 'Fournisseur', 'Article', 'Code article', 'Unité', 'Prix unitaire',
            'Devise', 'Quantité', 'Valeur', 'N° lot', 'N° commande', 'Statut',
        ], array_map(static fn ($l) => [
            $l['numero'], $l['date'], $l['fournisseur'], $l['article'], $l['code_article'], $l['unite'],
            $l['prix_unitaire'], $l['devise'], $l['quantite'], $l['valeur'], $l['numero_lot'], $l['numero_commande'], $l['statut'],
        ], $payload['data']['lignes'] ?? []));
    }

    private function csvResponse(string $prefix, array $headers, array $rows)
    {
        $filename = $prefix . '_' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($handle, $row, ';');
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * 9. Rapport Fournisseur
     */
    public function rapportFournisseur(Request $request)
    {
        try {
            $fournisseurId = $request->input('fournisseur_id');
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');

            $query = Partenaire::with([
                'produits',
                'bonCommandes' => function($q) use ($dateDebut, $dateFin) {
                    $q->whereIn('statut', ['REÇU', 'REÇU PARTIELLEMENT'])
                      ->where('statut_validation', '!=', 'REJETÉ');
                    if ($dateDebut) {
                        $q->whereDate('date_commande', '>=', $dateDebut);
                    }
                    if ($dateFin) {
                        $q->whereDate('date_commande', '<=', $dateFin);
                    }
                }
            ])->where('type', 'fournisseur');

            if ($fournisseurId) {
                $query->where('id', $fournisseurId);
            }

            $fournisseurs = $query->get();

            $data = [];
            foreach ($fournisseurs as $fournisseur) {
                $totalCommandes = $fournisseur->bonCommandes->count();
                $totalProduits = $fournisseur->bonCommandes->sum(function($bon) {
                    return $bon->lignes->sum('quantite_recue');
                });

                // Montant basé sur les prix de réception (mouvement_stock + lot),
                // avec repli sur la quantité reçue × prix unitaire si aucune réception liée.
                $totalMontant = 0;
                foreach ($fournisseur->bonCommandes as $bon) {
                    $bon->loadMissing('lignes');
                    foreach ($bon->lignes as $ligne) {
                        $mouvements = MouvementStock::where('reference_document', $bon->numero_commande)
                            ->where('id_type_mouvement', 1)
                            ->where('statut_validation', 'VALIDÉ')
                            ->whereHas('lot', fn($q) => $q->where('id_produit', $ligne->id_produit))
                            ->with('lot')
                            ->get();
                        if ($mouvements->isNotEmpty()) {
                            foreach ($mouvements as $m) {
                                $totalMontant += $m->quantite * (float) ($m->lot->prix_achat_ht_unitaire ?? $ligne->prix_unitaire_ht);
                            }
                        } else {
                            $totalMontant += (float) $ligne->quantite_recue * (float) ($ligne->prix_unitaire_ht ?? 0);
                        }
                    }
                }

                $data[] = [
                    'fournisseur' => $fournisseur,
                    'statistiques' => [
                        'total_commandes' => $totalCommandes,
                        'total_montant' => $totalMontant,
                        'total_produits' => $totalProduits,
                        'moyenne_par_commande' => $totalCommandes > 0 ? $totalMontant / $totalCommandes : 0,
                    ]
                ];
            }

            $collator = new \Collator('fr_FR');
            $collator->setStrength(\Collator::PRIMARY);
            usort($data, function ($a, $b) use ($collator) {
                return $collator->compare((string)($a['fournisseur']->nom ?? ''), (string)($b['fournisseur']->nom ?? ''));
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'message' => 'Rapport fournisseur récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function exportFournisseurCsv(Request $request)
    {
        $payload = $this->rapportFournisseur($request)->getData(true);
        return $this->csvResponse('rapport-fournisseurs', [
            'Fournisseur', 'N° commandes', 'Montant total', 'Produits', 'Moyenne/commande',
        ], array_map(static fn ($f) => [
            $f['fournisseur']['nom'],
            $f['statistiques']['total_commandes'],
            $f['statistiques']['total_montant'],
            $f['statistiques']['total_produits'],
            $f['statistiques']['moyenne_par_commande'],
        ], $payload['data'] ?? []));
    }

    /**
     * 10. Mouvement Produit
     */
    public function mouvementProduit(Request $request)
    {
        try {
            $produitId = $request->input('produit_id');
            $dateDebut = $request->input('date_debut', now()->startOfMonth());
            $dateFin = $request->input('date_fin', now());
            $magasinId = $request->input('magasin_id');

            $query = MouvementStock::with([
                'lot.produit',
                'lot.magasin',
                'typeMouvement',
                'utilisateur'
            ])->whereBetween('date_mouvement', [$dateDebut, $dateFin]);

            if ($produitId) {
                $query->whereHas('lot.produit', function($q) use ($produitId) {
                    $q->where('id', $produitId);
                });
            }
            if ($magasinId) {
                $query->whereHas('lot', function($q) use ($magasinId) {
                    $q->where('id_magasin', $magasinId);
                });
            }

            $mouvements = $query->orderBy('date_mouvement', 'desc')->get();

            // Regrouper par produit
            $mouvementsParProduit = [];
            foreach ($mouvements as $mvt) {
                $key = $mvt->lot->id_produit;
                if (!isset($mouvementsParProduit[$key])) {
                    $mouvementsParProduit[$key] = [
                        'produit' => $mvt->lot->produit,
                        'entrees' => 0,
                        'sorties' => 0,
                        'mouvements' => []
                    ];
                }
                if ($mvt->typeMouvement->sens === 1) {
                    $mouvementsParProduit[$key]['entrees'] += $mvt->quantite;
                } else {
                    $mouvementsParProduit[$key]['sorties'] += $mvt->quantite;
                }
                $mouvementsParProduit[$key]['mouvements'][] = $mvt;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'mouvements_par_produit' => $mouvementsParProduit,
                    'statistiques' => [
                        'total_mouvements' => $mouvements->count(),
                        'total_entrees' => $mouvements->where('typeMouvement.sens', 1)->sum('quantite'),
                        'total_sorties' => $mouvements->where('typeMouvement.sens', -1)->sum('quantite'),
                    ]
                ],
                'message' => 'Rapport mouvement produit récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 11. Inventaire Théorique
     */
    public function inventaireTheorique(Request $request)
    {
        try {
            if (!Auth::check() || !Auth::user()->hasRole('ADMIN')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès réservé à l\'administrateur'
                ], 403);
            }

            $magasinId = $request->input('magasin_id');
            $categorieId = $request->input('categorie_id');

            $query = Produit::with(['categorie', 'unite']);

            if ($categorieId) {
                $query->where('id_categorie', $categorieId);
            }

            $produits = $query->get();

            $inventaireTheorique = [];
            foreach ($produits as $produit) {
                $stockTotal = $produit->getStockTotal();
                if ($stockTotal > 0) {
                    $inventaireTheorique[] = [
                        'produit' => $produit,
                        'stock_theorique' => $stockTotal,
                        'unite' => $produit->unite->symbole,
                        'valeur' => $stockTotal * ($produit->getDernierPrixAchat()->prix_achat_ht ?? 0),
                    ];
                }
            }

            // Trier : Food d'abord puis Lessiviel, puis ordre alphabétique (insensible aux accents)
            $collator = new \Collator('fr_FR');
            $collator->setStrength(\Collator::PRIMARY);
            usort($inventaireTheorique, function($a, $b) use ($collator) {
                $catA = (string)($a['produit']->categorie->nom ?? '');
                $catB = (string)($b['produit']->categorie->nom ?? '');
                $aLessiviel = ($catA === 'Lessiviel') ? 1 : 0;
                $bLessiviel = ($catB === 'Lessiviel') ? 1 : 0;
                if ($aLessiviel !== $bLessiviel) {
                    return $aLessiviel - $bLessiviel;
                }
                return $collator->compare($a['produit']->nom, $b['produit']->nom);
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'inventaire' => $inventaireTheorique,
                    'statistiques' => [
                        'total_produits' => count($inventaireTheorique),
                        'total_stock' => array_sum(array_column($inventaireTheorique, 'stock_theorique')),
                        'total_valeur' => array_sum(array_column($inventaireTheorique, 'valeur')),
                    ]
                ],
                'message' => 'Inventaire théorique récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 12. Inventaire Théorique Valorisée
     */
    public function inventaireTheoriqueValorisee(Request $request)
    {
        try {
            if (!Auth::check() || !Auth::user()->hasRole('ADMIN')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès réservé à l\'administrateur'
                ], 403);
            }

            $magasinId = $request->input('magasin_id');
            $categorieId = $request->input('categorie_id');

            $query = Produit::with(['categorie', 'unite']);

            if ($categorieId) {
                $query->where('id_categorie', $categorieId);
            }

            $produits = $query->get();

            $inventaireValorise = [];
            $totalValeur = 0;

            foreach ($produits as $produit) {
                $stockTotal = $produit->getStockTotal();
                if ($stockTotal > 0) {
                    $dernierPrix = $produit->getDernierPrixAchat();
                    $prixUnitaire = $dernierPrix->prix_achat_ht ?? 0;
                    $valeur = $stockTotal * $prixUnitaire;
                    $totalValeur += $valeur;

                    $inventaireValorise[] = [
                        'produit' => $produit,
                        'stock_theorique' => $stockTotal,
                        'prix_unitaire' => $prixUnitaire,
                        'devise' => $dernierPrix ? $dernierPrix->devise->code : 'USD',
                        'valeur_totale' => $valeur,
                        'categorie' => $produit->categorie->nom ?? 'Non classé',
                    ];
                }
            }

            // Trier par valeur décroissante
            usort($inventaireValorise, function($a, $b) {
                return $b['valeur_totale'] - $a['valeur_totale'];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'inventaire' => $inventaireValorise,
                    'statistiques' => [
                        'total_produits' => count($inventaireValorise),
                        'total_stock' => array_sum(array_column($inventaireValorise, 'stock_theorique')),
                        'total_valeur' => $totalValeur,
                        'devise' => $inventaireValorise[0]['devise'] ?? 'USD',
                    ]
                ],
                'message' => 'Inventaire théorique valorisée récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 13. Consommations Clients
     */
    public function consommationsClients(Request $request)
    {
        try {
            $clientId = $request->input('client_id');
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');

            // Récupérer tous les clients (y compris ceux sans type_client renseigné, ex. FONCTIONNEMENT)
            $clientsQuery = Partenaire::where(function ($q) {
                $q->whereIn('type_client', ['aerien', 'non_aerien'])
                  ->orWhereIn('type', ['client', 'both']);
            });
            if ($clientId) {
                $clientsQuery->where('id', $clientId);
            }
            $clients = $clientsQuery->get();

            $consommations = [];
            foreach ($clients as $client) {
                // Sorties de stock validées pour ce client (type 2 = sortie)
                $mouvementsQuery = MouvementStock::with(['lot.produit.unite', 'typeMouvement'])
                    ->where('id_partenaire', $client->id)
                    ->where('id_type_mouvement', 2)
                    ->where('statut_validation', 'VALIDÉ');

                if ($dateDebut) {
                    $mouvementsQuery->whereDate('date_mouvement', '>=', $dateDebut);
                }
                if ($dateFin) {
                    $mouvementsQuery->whereDate('date_mouvement', '<=', $dateFin);
                }

                $mouvements = $mouvementsQuery->get();

                $totalSorties = $mouvements->count();
                $totalProduits = 0;
                $totalValeur = 0;
                $detailsParProduit = [];

                foreach ($mouvements as $mouvement) {
                    $qte = abs((float) $mouvement->quantite);
                    $prix = (float) ($mouvement->lot->prix_achat_ht_unitaire ?? 0);
                    $valeur = $qte * $prix;
                    $totalProduits += $qte;
                    $totalValeur += $valeur;
                    $produit = $mouvement->lot->produit ?? null;
                    if ($produit) {
                        $key = $produit->id;
                        if (!isset($detailsParProduit[$key])) {
                            $detailsParProduit[$key] = [
                                'produit' => $produit,
                                'quantite_totale' => 0,
                                'valeur_totale' => 0,
                            ];
                        }
                        $detailsParProduit[$key]['quantite_totale'] += $qte;
                        $detailsParProduit[$key]['valeur_totale'] += $valeur;
                    }
                }

                if ($totalSorties > 0) {
                    $details = array_map(function ($d) {
                        $d['quantite_totale'] = round($d['quantite_totale'], 2);
                        $d['valeur_totale'] = round($d['valeur_totale'], 3);
                        return $d;
                    }, array_values($detailsParProduit));

                    $consommations[] = [
                        'client' => $client,
                        'total_commandes' => $totalSorties,
                        'total_produits' => round($totalProduits, 2),
                        'total_valeur' => round($totalValeur, 3),
                        // Moyenne par sortie en valeur ($) — affichée en devise dans la page
                        'moyenne_par_commande' => round($totalValeur / $totalSorties, 2),
                        'details_produits' => $details,
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'consommations' => $consommations,
                    'statistiques' => [
                        'total_clients' => count($consommations),
                        'total_commandes' => array_sum(array_column($consommations, 'total_commandes')),
                        'total_produits' => array_sum(array_column($consommations, 'total_produits')),
                        'total_valeur' => round(array_sum(array_column($consommations, 'total_valeur')), 3),
                    ]
                ],
                'message' => 'Rapport consommations clients récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function consommationClientDetail(Request $request, $clientId)
    {
        try {
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');

            $client = Partenaire::findOrFail($clientId);

            $mouvementsQuery = MouvementStock::with(['lot.produit.unite', 'lot.magasin', 'typeMouvement', 'partenaire'])
                ->where('id_partenaire', $clientId)
                ->where('id_type_mouvement', 2)
                ->where('statut_validation', 'VALIDÉ');

            if ($dateDebut) {
                $mouvementsQuery->whereDate('date_mouvement', '>=', $dateDebut);
            }
            if ($dateFin) {
                $mouvementsQuery->whereDate('date_mouvement', '<=', $dateFin);
            }

            $mouvements = $mouvementsQuery->orderByDesc('date_mouvement')->get();

            $totalProduits = 0;
            $totalValeur = 0;
            $detailsParProduit = [];

            foreach ($mouvements as $mouvement) {
                $qty = abs($mouvement->quantite);
                $prix = $mouvement->lot->prix_achat_ht_unitaire ?? 0;
                $valeur = $qty * $prix;
                $totalProduits += $qty;
                $totalValeur += $valeur;

                $produit = $mouvement->lot->produit ?? null;
                $produitId = $produit?->id ?? 0;
                if (!isset($detailsParProduit[$produitId])) {
                    $detailsParProduit[$produitId] = [
                        'produit' => $produit,
                        'quantite_totale' => 0,
                        'valeur_totale' => 0,
                        'nombre_sorties' => 0,
                    ];
                }
                $detailsParProduit[$produitId]['quantite_totale'] += $qty;
                $detailsParProduit[$produitId]['valeur_totale'] += $valeur;
                $detailsParProduit[$produitId]['nombre_sorties']++;
            }

            usort($detailsParProduit, fn($a, $b) => $b['valeur_totale'] <=> $a['valeur_totale']);

            $details = array_map(function ($d) {
                $d['quantite_totale'] = round($d['quantite_totale'], 2);
                $d['valeur_totale'] = round($d['valeur_totale'], 2);
                return $d;
            }, array_values($detailsParProduit));

            return response()->json([
                'success' => true,
                'data' => [
                    'client' => $client,
                    'mouvements' => $mouvements,
                    'details_produits' => $details,
                    'statistiques' => [
                        'total_sorties' => $mouvements->count(),
                        'total_produits' => round($totalProduits, 2),
                        'total_valeur' => round($totalValeur, 2),
                        'moyenne_par_sortie' => $mouvements->count() > 0 ? round($totalProduits / $mouvements->count(), 2) : 0,
                    ]
                ],
                'message' => 'Détail consommation client récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du détail',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function exportConsommationsClientsCsv(Request $request)
    {
        $payload = $this->consommationsClients($request)->getData(true);
        return $this->csvResponse('consommations-clients', [
            'Client', 'N° commandes', 'Produits', 'Valeur totale', 'Moyenne/commande',
        ], array_map(static fn ($c) => [
            $c['client']['nom'],
            $c['total_commandes'],
            $c['total_produits'],
            $c['total_valeur'] ?? 0,
            $c['moyenne_par_commande'],
        ], $payload['data']['consommations'] ?? []));
    }

    /**
     * 14. Rapport Rupture de Stock (quantité = 0)
     */
    public function ruptureStock(Request $request)
    {
        try {
            $magasinId = $request->input('magasin_id');

            $produits = Produit::with(['categorie', 'unite'])
                ->when($magasinId, function($q) use ($magasinId) {
                    $q->whereHas('lots', fn($l) => $l->where('id_magasin', $magasinId));
                })
                ->get();

            $ruptures = [];
            foreach ($produits as $produit) {
                $lots = $produit->lots()
                    ->where('statut_validation', 'VALIDÉ')
                    ->nonPerime()
                    ->when($magasinId, fn($q) => $q->where('id_magasin', $magasinId))
                    ->get();

                $quantiteTotale = $lots->sum('quantite_disponible');

                if ((float) $quantiteTotale <= 0) {
                    $ruptures[] = [
                        'produit' => $produit,
                        'quantite_totale' => 0,
                        'seuil_alerte' => $produit->seuil_alerte ?? 0,
                        'lots' => $lots->toArray(),
                    ];
                }
            }

            $collator = new \Collator('fr_FR');
            $collator->setStrength(\Collator::PRIMARY);
            usort($ruptures, function($a, $b) use ($collator) {
                $catA = (string)($a['produit']->categorie->nom ?? '');
                $catB = (string)($b['produit']->categorie->nom ?? '');
                $aLessiviel = ($catA === 'Lessiviel') ? 1 : 0;
                $bLessiviel = ($catB === 'Lessiviel') ? 1 : 0;
                if ($aLessiviel !== $bLessiviel) {
                    return $aLessiviel - $bLessiviel;
                }
                return $collator->compare($a['produit']->nom, $b['produit']->nom);
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'ruptures' => $ruptures,
                    'statistiques' => [
                        'total_ruptures' => count($ruptures),
                        'total_produits_epuises' => count($ruptures),
                        'quantite_manquante' => array_sum(array_column($ruptures, 'seuil_alerte')),
                    ]
                ],
                'message' => 'Rapport rupture de stock récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * 15. Rapport Stock Bas (0 < quantité <= seuil_alerte)
     */
    public function stockBas(Request $request)
    {
        try {
            $magasinId = $request->input('magasin_id');

            $produits = Produit::with(['categorie', 'unite'])
                ->where('actif', true)
                ->when($magasinId, function($q) use ($magasinId) {
                    $q->whereHas('lots', fn($l) => $l->where('id_magasin', $magasinId));
                })
                ->get();

            $stockBas = [];
            foreach ($produits as $produit) {
                $lots = $produit->lots()
                    ->with('magasin')
                    ->where('statut_validation', 'VALIDÉ')
                    ->nonPerime()
                    ->when($magasinId, fn($q) => $q->where('id_magasin', $magasinId))
                    ->get();

                $quantiteTotale = $lots->sum('quantite_disponible');
                $seuil = $produit->seuil_alerte ?? 0;

                // Alertes : seuil global + seuils spécifiques par magasin
                $alertes = $produit->getStockBasAlerts();
                if ($magasinId) {
                    // Filtre magasin : ne garder que l'alerte globale (stock du magasin
                    // vs seuil global) et les alertes de ce magasin
                    $alertes = array_values(array_filter($alertes, function ($a) use ($magasinId, $quantiteTotale, $seuil) {
                        if ($a['type'] === 'magasin') {
                            return (int) $a['id_magasin'] === (int) $magasinId;
                        }
                        return $seuil > 0 && $quantiteTotale > 0 && $quantiteTotale <= $seuil;
                    }));
                    // Seuil spécifique du magasin prioritaire pour l'affichage
                    $seuilSpecifique = $produit->seuilsMagasin()->where('id_magasin', $magasinId)->value('seuil_alerte');
                    if ($seuilSpecifique) {
                        $seuil = (int) $seuilSpecifique;
                    }
                }

                if (count($alertes) > 0) {
                    $stockBas[] = [
                        'produit' => $produit,
                        'quantite_totale' => $quantiteTotale,
                        'seuil_alerte' => $seuil,
                        'details_magasin' => array_values(array_filter($alertes, fn($a) => $a['type'] === 'magasin')),
                        'lots' => $lots->toArray(),
                    ];
                }
            }

            $collator = new \Collator('fr_FR');
            $collator->setStrength(\Collator::PRIMARY);
            usort($stockBas, function($a, $b) use ($collator) {
                $catA = (string)($a['produit']->categorie->nom ?? '');
                $catB = (string)($b['produit']->categorie->nom ?? '');
                $aLessiviel = ($catA === 'Lessiviel') ? 1 : 0;
                $bLessiviel = ($catB === 'Lessiviel') ? 1 : 0;
                if ($aLessiviel !== $bLessiviel) {
                    return $aLessiviel - $bLessiviel;
                }
                return $collator->compare($a['produit']->nom, $b['produit']->nom);
            });

            $totalStockBas = count($stockBas);
            $quantiteManquante = array_sum(array_map(fn($r) => $r['seuil_alerte'] - $r['quantite_totale'], $stockBas));

            return response()->json([
                'success' => true,
                'data' => [
                    'stocks_bas' => $stockBas,
                    'statistiques' => [
                        'total_stocks_bas' => $totalStockBas,
                        'quantite_manquante' => $quantiteManquante,
                    ]
                ],
                'message' => 'Rapport stock bas récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du rapport',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Toutes les variations de prix des produits (hausses et baisses),
     * triées par amplitude de variation décroissante.
     */
    public function variationsPrix(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');

            $query = DB::table('historique_prix')
                ->join('produits', 'historique_prix.id_produit', '=', 'produits.id')
                ->where('produits.actif', true)
                ->whereNull('historique_prix.deleted_at')
                ->whereNotNull('historique_prix.prix_achat_ht');

            if ($dateFin) {
                $query->where('historique_prix.date_application', '<=', $dateFin);
            }

            $derniersPrix = $query
                ->orderBy('historique_prix.id', 'desc')
                ->get(['historique_prix.id_produit', 'historique_prix.prix_achat_ht', 'historique_prix.date_application', 'produits.nom']);

            $variations = collect($derniersPrix)
                ->groupBy('id_produit')
                ->map(function ($entrees) {
                    $entrees = $entrees->values();
                    if ($entrees->count() < 2) {
                        return null;
                    }

                    $nouveau = $entrees->first();
                    $ancien = $entrees->get(1);
                    $ancienPrix = (float) $ancien->prix_achat_ht;
                    $nouveauPrix = (float) $nouveau->prix_achat_ht;
                    $variation = $nouveauPrix - $ancienPrix;
                    return [
                        'id' => (int) $nouveau->id_produit,
                        'nom' => $nouveau->nom,
                        'ancien_prix' => $ancienPrix,
                        'nouveau_prix' => $nouveauPrix,
                        'variation' => round($variation, 3),
                        'pourcentage' => $ancienPrix != 0 ? round(($variation / $ancienPrix) * 100, 1) : 0,
                        'type' => $variation > 0.0001 ? 'hausse' : ($variation < -0.0001 ? 'baisse' : 'stable'),
                        'date' => Carbon::parse($nouveau->date_application)->format('d/m/Y'),
                    ];
                })
                ->filter()
                ->sortByDesc(fn($item) => abs($item['variation']))
                ->values();

            return response()->json([
                'success' => true,
                'data' => [
                    'variations' => $variations,
                    'statistiques' => [
                        'total' => $variations->count(),
                        'hausses' => $variations->where('type', 'hausse')->count(),
                        'baisses' => $variations->where('type', 'baisse')->count(),
                        'stables' => $variations->where('type', 'stable')->count(),
                    ]
                ],
                'message' => 'Variations de prix récupérées avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des variations',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
