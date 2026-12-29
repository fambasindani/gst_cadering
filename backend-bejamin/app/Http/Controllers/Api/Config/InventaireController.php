<?php

namespace App\Http\Controllers\Api\Config;

use App\Helpers\CodeGenerator;
use App\Http\Controllers\Controller;
use App\Models\Inventaire;
use App\Models\PeriodeInventaire;
use App\Models\Produit;
use App\Models\Lot;
use App\Models\MouvementStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventaireController extends Controller
{
    /**
     * Liste des inventaires
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->input('per_page', 15);
            $periodeId = $request->input('periode_id');
            $magasinId = $request->input('magasin_id');
            $produitId = $request->input('produit_id');
            $search = $request->input('search');
            $sortBy = $request->input('sort_by', 'id');
            $sortOrder = $request->input('sort_order', 'desc');

            $query = Inventaire::with(['periodeInventaire', 'produit.categorie', 'magasin', 'utilisateur']);

            if ($search) {
                $query->whereHas('produit', function ($q) use ($search) {
                    $q->where('nom', 'like', "%{$search}%")
                      ->orWhere('code_article', 'like', "%{$search}%");
                });
            }

            if ($periodeId) {
                $query->where('id_periode_inventaire', $periodeId);
            }

            if ($magasinId) {
                $query->where('id_magasin', $magasinId);
            }

            if ($produitId) {
                $query->where('id_produit', $produitId);
            }

            $data = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

            // Le stock théorique est recalculé en direct pour une période en cours.
            // Pour une période clôturée, on conserve le théorique historique figé à la saisie.
            foreach ($data as $inventaire) {
                $theoriqueStocke = round((float) $inventaire->stock_theorique, 3);
                $estCloture = $inventaire->periodeInventaire && $inventaire->periodeInventaire->statut === 'CLOTURE';
                $theorique = $estCloture
                    ? $theoriqueStocke
                    : $this->getStockTheoriqueActuel((int) $inventaire->id_produit, (int) $inventaire->id_magasin);
                $inventaire->stock_theorique = $theorique;
                $inventaire->ecart = round((float) $inventaire->stock_physique_compte - $theorique, 3);
                $this->masquerTheorique($inventaire);
            }

            return response()->json([
                'success' => true,
                'data' => $data,
                'message' => 'Liste des inventaires récupérée avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des données',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Stock théorique actuel : somme des lots VALIDÉS non épuisés d'un produit dans un magasin.
     * Recalculé en direct car la valeur figée à la saisie peut être obsolète.
     */
    private function getStockTheoriqueActuel(int $idProduit, int $idMagasin): float
    {
        return round((float) Lot::where('id_produit', $idProduit)
            ->where('id_magasin', $idMagasin)
            ->where('statut_validation', 'VALIDÉ')
            ->where('quantite_disponible', '>', 0)
            ->sum('quantite_disponible'), 3);
    }

    /**
     * Seul un ADMIN / Super ADMIN voit les quantités théoriques,
     * les rapports et peut valider/clôturer l'inventaire.
     */
    private function estAdmin(): bool
    {
        return Auth::check() && Auth::user()->hasRole('ADMIN');
    }

    /**
     * Masque les données théoriques/écarts pour les personnes qui font l'inventaire.
     */
    private function masquerTheorique($inventaire)
    {
        if (!$this->estAdmin()) {
            $inventaire->makeHidden(['stock_theorique', 'ecart', 'ecart_saisie']);
        }
        return $inventaire;
    }

    /**
     * Date d'application d'un ajustement d'inventaire : dans la période d'inventaire
     * (maintenant si la période est encore en cours, sinon le dernier jour de la période).
     */
    private function dateAjustementInventaire(PeriodeInventaire $periode): Carbon
    {
        $fin = Carbon::parse($periode->date_fin)->endOfDay();
        return now()->lt($fin) ? now() : $fin;
    }

    /**
     * Applique un delta de stock sur un produit/magasin :
     *  - delta > 0 : crée un lot d'ajustement + mouvement type 3
     *  - delta < 0 : retire du stock en FIFO + mouvements type 4
     */
    private function appliquerDeltaStock(int $idProduit, int $idMagasin, float $delta, PeriodeInventaire $periode, string $suffixeReference = ''): array
    {
        $delta = round($delta, 3);
        if (abs($delta) < 0.000001) {
            return ['ajuste' => false, 'ajoute' => 0, 'retire' => 0];
        }

        $dateAjustement = $this->dateAjustementInventaire($periode);
        $reference = 'INV-' . $periode->id . '-' . $idProduit . $suffixeReference;
        $commentaire = 'Ajustement inventaire : ' . $periode->libelle . ($suffixeReference ? ' (modification)' : '');
        $ajoute = 0;
        $retire = 0;

        if ($delta > 0) {
            $numeroLot = CodeGenerator::lot();
            $lot = Lot::create([
                'id_produit' => $idProduit,
                'id_magasin' => $idMagasin,
                'numero_lot' => $numeroLot,
                'code_qr' => Lot::generateQrCode($numeroLot),
                'quantite_recue' => $delta,
                'quantite_disponible' => $delta,
                'date_peremption' => $dateAjustement->copy()->addYears(10)->toDateString(),
                'date_reception' => $dateAjustement,
                'valide_par' => Auth::id(),
                'date_validation' => now(),
                'statut_validation' => 'VALIDÉ',
                'commentaire' => $commentaire,
            ]);
            // Le lot doit exister dans la période d'inventaire (created_at à la date d'ajustement)
            DB::table('lots')->where('id', $lot->id)->update([
                'created_at' => $dateAjustement,
                'updated_at' => $dateAjustement,
            ]);

            MouvementStock::create([
                'id_lot' => $lot->id,
                'id_type_mouvement' => 3, // Ajustement positif
                'quantite' => $delta,
                'date_mouvement' => $dateAjustement,
                'id_utilisateur' => Auth::id(),
                'reference_document' => $reference,
                'commentaire' => $commentaire,
                'id_periode_inventaire' => $periode->id,
                'valide_par' => Auth::id(),
                'date_validation' => now(),
                'statut_validation' => 'VALIDÉ',
            ]);

            $ajoute = $delta;
        } else {
            $objectif = abs($delta);
            $lots = Lot::where('id_produit', $idProduit)
                ->where('id_magasin', $idMagasin)
                ->where('statut_validation', 'VALIDÉ')
                ->where('quantite_disponible', '>', 0)
                ->orderBy('id', 'asc')
                ->get();

            foreach ($lots as $lot) {
                if ($objectif <= 0) {
                    break;
                }
                $retrait = round(min((float) $lot->quantite_disponible, (float) $objectif), 3);
                $lot->decrement('quantite_disponible', $retrait);
                $objectif -= $retrait;
                $retire += $retrait;

                MouvementStock::create([
                    'id_lot' => $lot->id,
                    'id_type_mouvement' => 4, // Ajustement négatif
                    'quantite' => $retrait,
                    'date_mouvement' => $dateAjustement,
                    'id_utilisateur' => Auth::id(),
                    'reference_document' => $reference,
                    'commentaire' => $commentaire,
                    'id_periode_inventaire' => $periode->id,
                    'valide_par' => Auth::id(),
                    'date_validation' => now(),
                    'statut_validation' => 'VALIDÉ',
                ]);
            }
        }

        return ['ajuste' => ($ajoute + $retire) > 0, 'ajoute' => $ajoute, 'retire' => $retire];
    }

    /**
     * Applique les comptages physiques de la période au stock réel.
     */
    private function appliquerAjustementsPeriode(PeriodeInventaire $periode): array
    {
        $inventaires = Inventaire::where('id_periode_inventaire', $periode->id)->get();
        $produitsAjustes = 0;
        $totalAjoute = 0;
        $totalRetire = 0;

        foreach ($inventaires as $inventaire) {
            $disponibleActuel = $this->getStockTheoriqueActuel((int) $inventaire->id_produit, (int) $inventaire->id_magasin);
            $delta = round((float) $inventaire->stock_physique_compte - $disponibleActuel, 3);
            $res = $this->appliquerDeltaStock(
                (int) $inventaire->id_produit,
                (int) $inventaire->id_magasin,
                $delta,
                $periode
            );

            if ($res['ajuste']) {
                $produitsAjustes++;
            }
            $totalAjoute += $res['ajoute'];
            $totalRetire += $res['retire'];
        }

        return [
            'produits_ajustes' => $produitsAjustes,
            'total_ajoute' => $totalAjoute,
            'total_retire' => $totalRetire,
        ];
    }

    /**
     * Stock théorique de tous les produits actifs pour un magasin (lecture seule).
     */
    public function theorique(Request $request)
    {
        try {
            $magasinId = (int) $request->input('magasin_id');
            if (!$magasinId) {
                return response()->json(['success' => false, 'message' => 'Magasin requis'], 422);
            }

            $stocks = Lot::where('id_magasin', $magasinId)
                ->where('statut_validation', 'VALIDÉ')
                ->where('quantite_disponible', '>', 0)
                ->selectRaw('id_produit, SUM(quantite_disponible) as stock')
                ->groupBy('id_produit')
                ->pluck('stock', 'id_produit');

            $produits = Produit::with('categorie')
                ->where('actif', true)
                ->get(['id', 'nom', 'code_article', 'id_categorie'])
                ->map(function ($p) use ($stocks) {
                    $row = [
                        'id_produit' => (int) $p->id,
                        'nom' => $p->nom,
                        'code_article' => $p->code_article,
                        'categorie' => $p->categorie->nom ?? '',
                    ];
                    if ($this->estAdmin()) {
                        $row['stock_theorique'] = round((float) ($stocks[$p->id] ?? 0), 3);
                    }
                    return $row;
                });

            // Tri : Food et autres d'abord, Lessiviel en dernier, puis ordre alphabétique (insensible aux accents)
            $collator = new \Collator('fr_FR');
            $collator->setStrength(\Collator::PRIMARY);
            $produits = $produits->sort(function ($a, $b) use ($collator) {
                $aLessiviel = (($a['categorie'] ?? '') === 'Lessiviel') ? 1 : 0;
                $bLessiviel = (($b['categorie'] ?? '') === 'Lessiviel') ? 1 : 0;
                if ($aLessiviel !== $bLessiviel) {
                    return $aLessiviel - $bLessiviel;
                }
                return $collator->compare($a['nom'], $b['nom']);
            })->values();

            return response()->json([
                'success' => true,
                'data' => $produits,
                'message' => 'Stock théorique récupéré avec succès'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du stock théorique',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Créer un inventaire (saisie de comptage)
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'id_periode_inventaire' => 'required|exists:periode_inventaire,id',
                'id_produit' => 'required|exists:produits,id',
                'id_magasin' => 'required|exists:magasins,id',
                'stock_physique_compte' => 'required|numeric|min:0',
                'commentaire' => 'nullable|string',
            ]);

            // Vérifier que la période est en cours
            $periode = PeriodeInventaire::findOrFail($validated['id_periode_inventaire']);
            if ($periode->statut !== 'EN_COURS') {
                return response()->json([
                    'success' => false,
                    'message' => 'L\'inventaire ne peut être saisi que pour une période en cours'
                ], 403);
            }

            // Calculer le stock théorique
            $stockTheorique = Lot::where('id_produit', $validated['id_produit'])
                ->where('id_magasin', $validated['id_magasin'])
                ->where('statut_validation', 'VALIDÉ')
                ->where('quantite_disponible', '>', 0)
                ->sum('quantite_disponible');

            // Vérifier si un inventaire existe déjà pour ce produit dans cette période
            $existing = Inventaire::where('id_periode_inventaire', $validated['id_periode_inventaire'])
                ->where('id_produit', $validated['id_produit'])
                ->where('id_magasin', $validated['id_magasin'])
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'Un inventaire existe déjà pour ce produit dans cette période'
                ], 422);
            }

            $inventaire = Inventaire::create([
                'id_periode_inventaire' => $validated['id_periode_inventaire'],
                'id_produit' => $validated['id_produit'],
                'id_magasin' => $validated['id_magasin'],
                'stock_theorique' => $stockTheorique,
                'stock_physique_compte' => $validated['stock_physique_compte'],
                'ecart_saisie' => $validated['stock_physique_compte'] - $stockTheorique,
                'date_saisie' => now(),
                'id_utilisateur' => Auth::id(),
                'commentaire' => $validated['commentaire'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->masquerTheorique($inventaire->load(['periodeInventaire', 'produit', 'magasin'])),
                'message' => 'Inventaire créé avec succès'
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création de l\'inventaire',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Détail d'un inventaire
     */
    public function show($id)
    {
        try {
            $inventaire = Inventaire::with(['periodeInventaire', 'produit', 'magasin', 'utilisateur'])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $this->masquerTheorique($inventaire),
                'message' => 'Détail de l\'inventaire récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Inventaire non trouvé'
            ], 404);
        }
    }

    /**
     * Créer plusieurs inventaires (saisie multiple de produits)
     */
    public function storeMultiple(Request $request)
    {
        try {
            $validated = $request->validate([
                'id_periode_inventaire' => 'required|exists:periode_inventaire,id',
                'id_magasin' => 'required|exists:magasins,id',
                'lignes' => 'required|array|min:1',
                'lignes.*.id_produit' => 'required|integer|distinct|exists:produits,id',
                'lignes.*.stock_physique_compte' => 'required|numeric|min:0',
                'lignes.*.commentaire' => 'nullable|string',
            ]);

            // Vérifier que la période est en cours
            $periode = PeriodeInventaire::findOrFail($validated['id_periode_inventaire']);
            if ($periode->statut !== 'EN_COURS') {
                return response()->json([
                    'success' => false,
                    'message' => 'L\'inventaire ne peut être saisi que pour une période en cours'
                ], 403);
            }

            // Produits déjà saisis pour cette période et ce magasin
            $dejaSaisis = Inventaire::where('id_periode_inventaire', $periode->id)
                ->where('id_magasin', $validated['id_magasin'])
                ->pluck('id_produit')
                ->map(fn($id) => (int) $id)
                ->all();

            $created = [];
            $ignores = [];

            DB::transaction(function () use ($validated, $periode, &$dejaSaisis, &$created, &$ignores) {
                foreach ($validated['lignes'] as $ligne) {
                    $idProduit = (int) $ligne['id_produit'];

                    if (in_array($idProduit, $dejaSaisis)) {
                        $ignores[] = $idProduit;
                        continue;
                    }

                    // Calculer le stock théorique
                    $stockTheorique = round((float) Lot::where('id_produit', $idProduit)
                        ->where('id_magasin', $validated['id_magasin'])
                        ->where('statut_validation', 'VALIDÉ')
                        ->where('quantite_disponible', '>', 0)
                        ->sum('quantite_disponible'), 3);

                    $inventaire = Inventaire::create([
                        'id_periode_inventaire' => $periode->id,
                        'id_produit' => $idProduit,
                        'id_magasin' => $validated['id_magasin'],
                        'stock_theorique' => $stockTheorique,
                        'stock_physique_compte' => $ligne['stock_physique_compte'],
                        'ecart_saisie' => $ligne['stock_physique_compte'] - $stockTheorique,
                        'date_saisie' => now(),
                        'id_utilisateur' => Auth::id(),
                        'commentaire' => $ligne['commentaire'] ?? null,
                    ]);

                    $created[] = $inventaire;
                    $dejaSaisis[] = $idProduit;
                }
            });

            $inventaires = Inventaire::with(['periodeInventaire', 'produit', 'magasin'])
                ->whereIn('id', collect($created)->pluck('id'))
                ->get();

            if (!$this->estAdmin()) {
                foreach ($inventaires as $inv) {
                    $this->masquerTheorique($inv);
                }
            }

            $message = count($created) . ' inventaire(s) créé(s) avec succès';
            if (count($ignores) > 0) {
                $message .= ', ' . count($ignores) . ' ignoré(s) (produit déjà saisi)';
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'cree' => count($created),
                    'ignores' => $ignores,
                    'inventaires' => $inventaires,
                ],
                'message' => $message
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création des inventaires',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Modifier un inventaire :
     * - période EN_COURS : créateur / admin
     * - période CLOTURE : ADMIN / Super ADMIN uniquement (avec réajustement du stock si déjà appliqué)
     */
    public function update(Request $request, $id)
    {
        try {
            $inventaire = Inventaire::with('periodeInventaire')->findOrFail($id);
            $periode = $inventaire->periodeInventaire;
            $estAdmin = $this->estAdmin();

            if ($periode->statut === 'CLOTURE' && !$estAdmin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Seul un administrateur peut modifier un inventaire clôturé'
                ], 403);
            }

            if ($periode->statut !== 'EN_COURS' && !$estAdmin) {
                return response()->json([
                    'success' => false,
                    'message' => 'L\'inventaire ne peut être modifié que pour une période en cours'
                ], 403);
            }

            $validated = $request->validate([
                'stock_physique_compte' => 'required|numeric|min:0',
                'commentaire' => 'nullable|string',
            ]);

            $anciennePhysique = (float) $inventaire->stock_physique_compte;
            $nouvellePhysique = (float) $validated['stock_physique_compte'];
            $stockApplique = MouvementStock::where('id_periode_inventaire', $periode->id)
                ->whereIn('id_type_mouvement', [3, 4])
                ->exists();

            DB::transaction(function () use ($inventaire, $validated, $periode, $anciennePhysique, $nouvellePhysique, $stockApplique, $estAdmin) {
                $inventaire->update([
                    'stock_physique_compte' => $validated['stock_physique_compte'],
                    'ecart_saisie' => $validated['stock_physique_compte'] - $inventaire->stock_theorique,
                    'commentaire' => $validated['commentaire'] ?? null,
                ]);

                // Modification ADMIN d'un inventaire déjà clôturé et appliqué au stock :
                // appliquer uniquement la différence entre l'ancien et le nouveau comptage.
                if ($estAdmin && $periode->statut === 'CLOTURE' && $stockApplique) {
                    $deltaModification = round($nouvellePhysique - $anciennePhysique, 3);
                    if (abs($deltaModification) >= 0.000001) {
                        $this->appliquerDeltaStock(
                            (int) $inventaire->id_produit,
                            (int) $inventaire->id_magasin,
                            $deltaModification,
                            $periode,
                            '-MOD-' . $inventaire->id . '-' . time()
                        );
                    }
                }
            });

            $inventaire->refresh();

            return response()->json([
                'success' => true,
                'data' => $this->masquerTheorique($inventaire->load(['periodeInventaire', 'produit', 'magasin'])),
                'message' => $periode->statut === 'CLOTURE'
                    ? 'Inventaire clôturé modifié avec succès (stock réajusté)'
                    : 'Inventaire mis à jour avec succès'
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Supprimer un inventaire
     */
    public function destroy($id)
    {
        try {
            $inventaire = Inventaire::findOrFail($id);

            $periode = $inventaire->periodeInventaire;
            if ($periode->statut !== 'EN_COURS') {
                return response()->json([
                    'success' => false,
                    'message' => 'L\'inventaire ne peut être supprimé que pour une période en cours'
                ], 403);
            }

            $inventaire->delete();

            return response()->json([
                'success' => true,
                'message' => 'Inventaire supprimé avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Générer les ajustements automatiques à partir des écarts
     */
    public function genererAjustements($periodeId)
    {
        try {
            if (!$this->estAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès réservé à l\'administrateur'
                ], 403);
            }

            $periode = PeriodeInventaire::findOrFail($periodeId);

            if ($periode->statut !== 'CLOTURE') {
                return response()->json([
                    'success' => false,
                    'message' => 'Les ajustements ne peuvent être générés que pour une période clôturée'
                ], 403);
            }

            $inventaires = Inventaire::with('produit')->where('id_periode_inventaire', $periodeId)->get();

            $ajustements = [];
            $totalEcart = 0;
            foreach ($inventaires as $inventaire) {
                // Écart figé à la saisie : conserve l'historique même après « Mise à jour stock »
                $ecart = round((float) $inventaire->ecart_saisie, 3);

                if (abs($ecart) < 0.000001) {
                    continue;
                }

                $totalEcart += $ecart;
                $ajustements[] = [
                    'produit' => $inventaire->produit->nom,
                    'ecart' => $ecart,
                    'stock_theorique' => round((float) $inventaire->stock_theorique, 3),
                    'stock_physique' => round((float) $inventaire->stock_physique_compte, 3),
                ];
            }

            if (empty($ajustements)) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'periode' => $periode->libelle,
                        'total_ecart' => 0,
                        'ajustements' => [],
                    ],
                    'message' => 'Aucun écart à ajuster'
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'periode' => $periode->libelle,
                    'total_ecart' => $totalEcart,
                    'ajustements' => $ajustements,
                ],
                'message' => 'Ajustements générés avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération des ajustements',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Mettre à jour le stock par rapport au stock physique compté
     */
    public function mettreAJourStock($periodeId)
    {
        try {
            if (!$this->estAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès réservé à l\'administrateur'
                ], 403);
            }

            $periode = PeriodeInventaire::findOrFail($periodeId);

            if ($periode->statut !== 'CLOTURE') {
                return response()->json([
                    'success' => false,
                    'message' => 'La mise à jour du stock ne peut être faite que pour une période clôturée'
                ], 403);
            }

            // Empêcher une double application sur la même période
            $dejaApplique = MouvementStock::where('id_periode_inventaire', $periodeId)
                ->whereIn('id_type_mouvement', [3, 4])
                ->exists();

            if ($dejaApplique) {
                return response()->json([
                    'success' => false,
                    'message' => 'La mise à jour du stock a déjà été appliquée pour cette période'
                ], 422);
            }

            $inventaires = Inventaire::where('id_periode_inventaire', $periodeId)->get();

            if ($inventaires->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'periode' => $periode->libelle,
                        'produits_ajustes' => 0,
                        'total_ajoute' => 0,
                        'total_retire' => 0,
                    ],
                    'message' => 'Aucun écart à appliquer'
                ]);
            }

            $produitsAjustes = 0;
            $totalAjoute = 0;
            $totalRetire = 0;

            $dateAjustement = $this->dateAjustementInventaire($periode);

            DB::transaction(function () use ($inventaires, $periode, $dateAjustement, &$produitsAjustes, &$totalAjoute, &$totalRetire) {
                foreach ($inventaires as $inventaire) {
                    // Recalculer le disponible actuel (le stock théorique figé à la saisie peut être obsolète)
                    $disponibleActuel = round((float) Lot::where('id_produit', $inventaire->id_produit)
                        ->where('id_magasin', $inventaire->id_magasin)
                        ->where('statut_validation', 'VALIDÉ')
                        ->where('quantite_disponible', '>', 0)
                        ->sum('quantite_disponible'), 3);

                    $delta = round((float) $inventaire->stock_physique_compte - $disponibleActuel, 3);

                    if (abs($delta) < 0.000001) {
                        continue;
                    }

                    $reference = 'INV-' . $periode->id . '-' . $inventaire->id_produit;
                    $commentaire = 'Ajustement inventaire : ' . $periode->libelle;

                    if ($delta > 0) {
                        // Excédent : créer un lot d'ajustement positif
                        $numeroLot = CodeGenerator::lot();
                        $lot = Lot::create([
                            'id_produit' => $inventaire->id_produit,
                            'id_magasin' => $inventaire->id_magasin,
                            'numero_lot' => $numeroLot,
                            'code_qr' => Lot::generateQrCode($numeroLot),
                            'quantite_recue' => $delta,
                            'quantite_disponible' => $delta,
                            'date_peremption' => $dateAjustement->copy()->addYears(10)->toDateString(),
                            'date_reception' => $dateAjustement,
                            'valide_par' => Auth::id(),
                            'date_validation' => now(),
                            'statut_validation' => 'VALIDÉ',
                            'commentaire' => $commentaire,
                        ]);
                        DB::table('lots')->where('id', $lot->id)->update([
                            'created_at' => $dateAjustement,
                            'updated_at' => $dateAjustement,
                        ]);

                        MouvementStock::create([
                            'id_lot' => $lot->id,
                            'id_type_mouvement' => 3, // Ajustement positif
                            'quantite' => $delta,
                            'date_mouvement' => $dateAjustement,
                            'id_utilisateur' => Auth::id(),
                            'reference_document' => $reference,
                            'commentaire' => $commentaire,
                            'id_periode_inventaire' => $periode->id,
                            'valide_par' => Auth::id(),
                            'date_validation' => now(),
                            'statut_validation' => 'VALIDÉ',
                        ]);

                        $produitsAjustes++;
                        $totalAjoute += $delta;
                    } else {
                        // Manquant : retirer du stock (FIFO, lot le plus ancien d'abord)
                        $objectif = abs($delta);
                        $retire = 0;
                        $lots = Lot::where('id_produit', $inventaire->id_produit)
                            ->where('id_magasin', $inventaire->id_magasin)
                            ->where('statut_validation', 'VALIDÉ')
                            ->where('quantite_disponible', '>', 0)
                            ->orderBy('id', 'asc')
                            ->get();

                        foreach ($lots as $lot) {
                            if ($objectif <= 0) {
                                break;
                            }
                            $retrait = round(min((float) $lot->quantite_disponible, (float) $objectif), 3);
                            $lot->decrement('quantite_disponible', $retrait);
                            $objectif -= $retrait;
                            $retire += $retrait;

                            MouvementStock::create([
                                'id_lot' => $lot->id,
                                'id_type_mouvement' => 4, // Ajustement négatif
                                'quantite' => $retrait,
                                'date_mouvement' => $dateAjustement,
                                'id_utilisateur' => Auth::id(),
                                'reference_document' => $reference,
                                'commentaire' => $commentaire,
                                'id_periode_inventaire' => $periode->id,
                                'valide_par' => Auth::id(),
                                'date_validation' => now(),
                                'statut_validation' => 'VALIDÉ',
                            ]);
                        }

                        if ($retire > 0) {
                            $produitsAjustes++;
                            $totalRetire += $retire;
                        }
                    }
                }
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'periode' => $periode->libelle,
                    'produits_ajustes' => $produitsAjustes,
                    'total_ajoute' => $totalAjoute,
                    'total_retire' => $totalRetire,
                ],
                'message' => $produitsAjustes > 0 ? 'Stock mis à jour avec succès' : 'Aucun écart à appliquer'
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour du stock',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Valider et clôturer l'inventaire :
     * le stock physique remplace le stock théorique (ajustements appliqués),
     * puis la période passe en CLOTURE. Action réalisée par l'utilisateur
     * qui fait l'inventaire (permission config:inventaire:update).
     */
    public function validerEtCloturer($periodeId)
    {
        try {
            if (!Auth::check()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Non authentifié'
                ], 401);
            }

            // La validation/clôture est réalisée par l'utilisateur qui fait l'inventaire,
            // pas par l'administrateur / Super ADMIN.
            if (Auth::user()->hasRole('ADMIN')) {
                return response()->json([
                    'success' => false,
                    'message' => 'La validation et la clôture de l\'inventaire doivent être effectuées par l\'utilisateur en charge de l\'inventaire, pas par l\'administrateur'
                ], 403);
            }

            if (!Auth::user()->hasPermission('config:inventaire:update')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Permission non accordée : config:inventaire:update'
                ], 403);
            }

            $periode = PeriodeInventaire::findOrFail($periodeId);

            if ($periode->statut === 'CLOTURE') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette période est déjà clôturée'
                ], 422);
            }

            if ($periode->statut !== 'EN_COURS') {
                return response()->json([
                    'success' => false,
                    'message' => 'Seule une période en cours peut être validée et clôturée'
                ], 422);
            }

            $nombreInventaires = Inventaire::where('id_periode_inventaire', $periode->id)->count();
            if ($nombreInventaires === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun inventaire saisi pour cette période'
                ], 422);
            }

            $resultat = DB::transaction(function () use ($periode) {
                $dejaApplique = MouvementStock::where('id_periode_inventaire', $periode->id)
                    ->whereIn('id_type_mouvement', [3, 4])
                    ->exists();

                $res = $dejaApplique
                    ? ['produits_ajustes' => 0, 'total_ajoute' => 0, 'total_retire' => 0]
                    : $this->appliquerAjustementsPeriode($periode);

                $periode->statut = 'CLOTURE';
                $periode->save();

                return $res;
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'periode' => $periode->libelle,
                    'statut' => 'CLOTURE',
                    'produits_ajustes' => $resultat['produits_ajustes'],
                    'total_ajoute' => $resultat['total_ajoute'],
                    'total_retire' => $resultat['total_retire'],
                    'stock_mis_a_jour' => true,
                ],
                'message' => 'Inventaire validé, stock mis à jour et période clôturée avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la validation et clôture de l\'inventaire',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Résumé de l'inventaire par période
     */
    public function resume($periodeId)
    {
        try {
            if (!$this->estAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès réservé à l\'administrateur'
                ], 403);
            }

            $periode = PeriodeInventaire::with(['magasin', 'inventaires.produit'])
                ->findOrFail($periodeId);

            $inventaires = $periode->inventaires;

            $totalTheorique = 0;
            $totalPhysique = 0;
            $totalEcart = 0;
            $ecartsPositifs = 0;
            $ecartsNegatifs = 0;
            $sansEcart = 0;

            foreach ($inventaires as $inventaire) {
                $theoriqueActuel = $periode->statut === 'CLOTURE'
                    ? round((float) $inventaire->stock_theorique, 3)
                    : $this->getStockTheoriqueActuel((int) $inventaire->id_produit, (int) $inventaire->id_magasin);
                $physique = round((float) $inventaire->stock_physique_compte, 3);
                $ecart = round($physique - $theoriqueActuel, 3);

                $totalTheorique += $theoriqueActuel;
                $totalPhysique += $physique;
                $totalEcart += $ecart;

                if ($ecart > 0.000001) {
                    $ecartsPositifs++;
                } elseif ($ecart < -0.000001) {
                    $ecartsNegatifs++;
                } else {
                    $sansEcart++;
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'periode' => [
                        'id' => $periode->id,
                        'libelle' => $periode->libelle,
                        'statut' => $periode->statut,
                        'magasin' => $periode->magasin->nom,
                    ],
                    'total_theorique' => round($totalTheorique, 3),
                    'total_physique' => round($totalPhysique, 3),
                    'total_ecart' => round($totalEcart, 3),
                    'ecarts_positifs' => $ecartsPositifs,
                    'ecarts_negatifs' => $ecartsNegatifs,
                    'sans_ecart' => $sansEcart,
                    'total' => [
                        'stock_theorique' => $totalTheorique,
                        'stock_physique' => $totalPhysique,
                        'ecart' => $totalEcart,
                    ],
                    'statistiques' => [
                        'nombre_produits' => $inventaires->count(),
                        'ecarts_positifs' => $ecartsPositifs,
                        'ecarts_negatifs' => $ecartsNegatifs,
                        'sans_ecart' => $sansEcart,
                    ],
                    'stock_mis_a_jour' => MouvementStock::where('id_periode_inventaire', $periodeId)
                        ->whereIn('id_type_mouvement', [3, 4])
                        ->exists(),
                ],
                'message' => 'Résumé de l\'inventaire récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du résumé',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}