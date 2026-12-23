<?php

namespace App\Http\Controllers\Api\Config;

use App\Http\Controllers\Controller;
use App\Models\Produit;
use App\Models\HistoriquePrix;
use App\Models\PrixCommande;
use App\Models\Magasin;
use App\Models\Devise;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use App\Helpers\CodeGenerator;

class ProduitController extends Controller
{
    /**
     * Liste des produits
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->input('per_page', 15);
            $search = $request->input('search');
            $categorieId = $request->input('categorie_id');
            $statutValidation = $request->input('statut_validation');
            $sortBy = $request->input('sort_by', 'id');
            $sortOrder = $request->input('sort_order', 'desc');

            $query = Produit::with(['categorie', 'unite', 'partenairePrincipal', 'ficheTechnique', 'validePar']);

            // Par défaut, seuls les produits validés sont utilisables/sélectionnables.
            // La page de gestion des produits passe statut_validation=all pour tout voir.
            if ($statutValidation === 'all' || $statutValidation === 'TOUS') {
                // tous les statuts
            } elseif ($statutValidation) {
                $query->where('statut_validation', $statutValidation);
            } else {
                $query->where('statut_validation', 'VALIDÉ');
            }

            if ($search) {
                $query->search($search);
            }

            if ($categorieId) {
                $query->byCategorie($categorieId);
            }

            $data = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $data,
                'message' => 'Liste des produits récupérée avec succès'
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
     * Créer un produit
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'code_article' => 'nullable|string|max:50|unique:produits,code_article|regex:/^[A-Z0-9 _-]+\/\d{1,3}\/\d{2}\/\d{4}(\/\d+)?$/i',
                'code_barre' => 'nullable|string|max:50|unique:produits,code_barre',
                'nom' => 'required|string|max:200',
                'description' => 'nullable|string',
                'id_categorie' => 'required|exists:categories,id',
                'id_partenaire_principal' => 'nullable|exists:partenaires,id',
                'id_unite' => 'required|exists:unites,id',
                'seuil_alerte' => 'nullable|integer|min:0',
                'actif' => 'nullable|boolean',
                // Prix
                'prix_achat_ht' => 'required|numeric|min:0',
                'id_devise' => 'required|exists:devises,id',
                'date_application' => 'nullable|date',
                'commentaire_prix' => 'nullable|string',
                // Seuils par magasin
                'seuils_magasin' => 'nullable|array',
                'seuils_magasin.*.id_magasin' => 'required|exists:magasins,id',
                'seuils_magasin.*.seuil_alerte' => 'required|integer|min:0',
            ], [
                'code_article.regex' => 'Le code doit respecter le format NOM/SEMAINE/MM/YYYY (ex: POMME/036/08/2026)',
            ]);

            // Auto-générer le code article si non fourni : NOM/SEMAINE/MM/YYYY
            if (empty($validated['code_article'])) {
                $validated['code_article'] = CodeGenerator::produitCode($validated['nom']);
            }

            // Créer le produit
            $produit = Produit::create([
                'code_article' => $validated['code_article'],
                'code_barre' => $validated['code_barre'] ?? null,
                'nom' => $validated['nom'],
                'description' => $validated['description'] ?? null,
                'id_categorie' => $validated['id_categorie'] ?? null,
                'id_partenaire_principal' => $validated['id_partenaire_principal'] ?? null,
                'id_unite' => $validated['id_unite'],
                'seuil_alerte' => $validated['seuil_alerte'] ?? 0,
                'actif' => $validated['actif'] ?? true,
                'statut_validation' => 'EN ATTENTE',
            ]);

            // Créer l'historique de prix
            HistoriquePrix::create([
                'id_produit' => $produit->id,
                'prix_achat_ht' => $validated['prix_achat_ht'],
                'id_devise' => $validated['id_devise'],
                'date_application' => $validated['date_application'] ?? now(),
                'commentaire' => $validated['commentaire_prix'] ?? 'Prix initial',
                'id_utilisateur' => Auth::id(),
            ]);

            // Prix initial dans prix_commande
            PrixCommande::create([
                'id_produit' => $produit->id,
                'prix_commande' => $validated['prix_achat_ht'],
                'id_devise' => $validated['id_devise'],
                'date' => $validated['date_application'] ?? now(),
                'origine' => 'initial',
                'commentaire' => 'Prix initial à la création du produit',
            ]);

            // Seuils d'alerte spécifiques par magasin
            $this->syncSeuilsMagasin($produit, $request->input('seuils_magasin'));

            return response()->json([
                'success' => true,
                'data' => $produit->load(['categorie', 'unite', 'partenairePrincipal', 'historiquePrix']),
                'message' => 'Produit créé avec succès. En attente de validation.'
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
                'message' => 'Erreur lors de la création du produit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Détail d'un produit
     */
    public function show($id)
    {
        try {
            $produit = Produit::with([
                'categorie',
                'unite',
                'partenairePrincipal',
                'ficheTechnique',
                'validePar',
                'seuilsMagasin.magasin',
                'historiquePrix' => function($query) {
                    $query->orderBy('date_application', 'desc');
                },
                'historiquePrix.devise',
                'historiquePrix.utilisateur'
            ])->findOrFail($id);

            // Ajouter le stock total
            $produit->stock_total = $produit->getStockTotal();

            return response()->json([
                'success' => true,
                'data' => $produit,
                'message' => 'Détail du produit récupéré avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Produit non trouvé'
            ], 404);
        }
    }

    /**
     * Modifier un produit
     */
    public function update(Request $request, $id)
    {
        try {
            $produit = Produit::findOrFail($id);

            $validated = $request->validate([
                'code_article' => "sometimes|required|string|max:50|unique:produits,code_article,{$id}|regex:/^[A-Z0-9 _-]+\/\d{1,3}\/\d{2}\/\d{4}(\/\d+)?$/i",
                'code_barre' => "nullable|string|max:50|unique:produits,code_barre,{$id}",
                'nom' => 'sometimes|required|string|max:200',
                'description' => 'nullable|string',
                'id_categorie' => 'sometimes|required|exists:categories,id',
                'id_partenaire_principal' => 'nullable|exists:partenaires,id',
                'id_unite' => 'sometimes|required|exists:unites,id',
                'seuil_alerte' => 'nullable|integer|min:0',
                'actif' => 'nullable|boolean',
                // Seuils par magasin
                'seuils_magasin' => 'nullable|array',
                'seuils_magasin.*.id_magasin' => 'required|exists:magasins,id',
                'seuils_magasin.*.seuil_alerte' => 'required|integer|min:0',
            ], [
                'code_article.regex' => 'Le code doit respecter le format NOM/SEMAINE/MM/YYYY (ex: POMME/036/08/2026)',
            ]);

            $produit->update($validated);

            // Toute modification remet le produit en attente de validation
            $produit->update([
                'statut_validation' => 'EN ATTENTE',
                'valide_par' => null,
                'date_validation' => null,
            ]);

            // Seuils d'alerte spécifiques par magasin
            $this->syncSeuilsMagasin($produit, $request->input('seuils_magasin'));

            return response()->json([
                'success' => true,
                'data' => $produit->load(['categorie', 'unite', 'partenairePrincipal', 'validePar']),
                'message' => 'Produit mis à jour avec succès. En attente de validation.'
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
     * Synchronise les seuils d'alerte par magasin du produit.
     * Les entrées sans seuil (> 0) sont ignorées ; les seuils absents du
     * tableau sont supprimés (le tableau reçu fait foi).
     */
    private function syncSeuilsMagasin(Produit $produit, $seuils): void
    {
        if (!is_array($seuils)) {
            return;
        }

        $conserves = [];
        foreach ($seuils as $s) {
            $idMagasin = (int) ($s['id_magasin'] ?? 0);
            $seuil = (int) ($s['seuil_alerte'] ?? 0);
            if ($idMagasin <= 0 || $seuil <= 0) {
                continue;
            }
            $pm = $produit->seuilsMagasin()->updateOrCreate(
                ['id_magasin' => $idMagasin],
                ['seuil_alerte' => $seuil]
            );
            $conserves[] = $pm->id;
        }

        $produit->seuilsMagasin()->whereNotIn('id', $conserves)->delete();
    }

    /**
     * Valider un produit (permission config:produits:validate)
     */
    public function valider($id)
    {
        try {
            // Vérification stricte : la permission est obligatoire, y compris pour un admin
            $user = Auth::user();
            if (!$user || !$user->hasPermission('config:produits:validate')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Permission non accordée : config:produits:validate'
                ], 403);
            }

            $produit = Produit::findOrFail($id);

            $produit->update([
                'statut_validation' => 'VALIDÉ',
                'valide_par' => Auth::id(),
                'date_validation' => now(),
            ]);

            return response()->json([
                'success' => true,
                'data' => $produit->load(['categorie', 'unite', 'partenairePrincipal', 'validePar']),
                'message' => 'Produit validé avec succès'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la validation du produit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Rejeter un produit (permission config:produits:validate)
     */
    public function rejeter($id)
    {
        try {
            $produit = Produit::findOrFail($id);

            $produit->update([
                'statut_validation' => 'REJETÉ',
                'valide_par' => Auth::id(),
                'date_validation' => now(),
            ]);

            return response()->json([
                'success' => true,
                'data' => $produit->load(['categorie', 'unite', 'partenairePrincipal', 'validePar']),
                'message' => 'Produit rejeté'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du rejet du produit',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Supprimer un produit
     */
    public function destroy($id)
    {
        try {
            $produit = Produit::findOrFail($id);

            // Vérifier si le produit a des lots
            if ($produit->lots()->count() > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ce produit a des lots associés. Supprimez-les d\'abord.'
                ], 403);
            }

            $produit->delete();

            return response()->json([
                'success' => true,
                'message' => 'Produit supprimé avec succès'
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
 * Stock d'un produit
 */
public function getStock($id)
{
    try {
        $produit = Produit::with(['categorie', 'unite'])->findOrFail($id);
        
        // Stock total
        $stockTotal = $produit->getStockTotal();
        
        // Prix moyen pondéré : Σ(prix_achat × quantite_disponible) / Σ(quantite_disponible) sur les lots VALIDÉ en stock (non périmés)
        $lots = $produit->lots()->where('statut_validation', 'VALIDÉ')->where('quantite_disponible', '>', 0)->nonPerime()->get();
        $qteTotale = 0;
        $valeurTotale = 0;
        $devisePonderee = null;
        foreach ($lots as $lot) {
            $qteTotale += (float) $lot->quantite_disponible;
            $valeurTotale += (float) $lot->prix_achat_ht_unitaire * (float) $lot->quantite_disponible;
            if (!$devisePonderee && $lot->id_devise) {
                $devisePonderee = $lot->id_devise;
            }
        }
        // Si aucun lot en stock n'a de prix, on renvoie null pour que le front
        // retombe sur le dernier prix de l'historique (au lieu d'afficher 0)
        $prixPondere = ($qteTotale > 0 && $valeurTotale > 0) ? round($valeurTotale / $qteTotale, 4) : null;
        
        // Stock par magasin (avec le seuil d'alerte spécifique du magasin, s'il existe)
        $magasins = Magasin::where('actif', true)->get();
        $seuilsParMagasin = $produit->seuilsMagasin()->pluck('seuil_alerte', 'id_magasin');
        $stockParMagasin = [];
        foreach ($magasins as $magasin) {
            $stockParMagasin[] = [
                'magasin' => $magasin->nom,
                'magasin_id' => $magasin->id,
                'stock' => $produit->getStockParMagasin($magasin->id),
                'seuil_alerte' => isset($seuilsParMagasin[$magasin->id]) ? (int) $seuilsParMagasin[$magasin->id] : null,
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'produit' => [
                    'id' => $produit->id,
                    'nom' => $produit->nom,
                    'code_article' => $produit->code_article,
                    'code_barre' => $produit->code_barre,
                    'unite' => $produit->unite->symbole ?? 'pc',
                ],
                'stock_total' => $stockTotal,
                'stock_par_magasin' => $stockParMagasin,
                'seuil_alerte' => $produit->seuil_alerte,
                'statut' => $stockTotal <= $produit->seuil_alerte ? '⚠️ Stock bas' : '✅ Stock normal',
                'prix_pondere' => $prixPondere,
                'devise_ponderee' => $devisePonderee ? Devise::find($devisePonderee) : null,
            ],
            'message' => 'Stock du produit récupéré avec succès'
        ]);

    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
        return response()->json([
            'success' => false,
            'message' => 'Produit non trouvé'
        ], 404);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Erreur lors de la récupération du stock',
            'error' => $e->getMessage()
        ], 500);
    }
}

    /**
     * Activer/Désactiver un produit
     */
    public function toggleActif($id)
    {
        try {
            $produit = Produit::findOrFail($id);
            $produit->actif = !$produit->actif;
            $produit->save();

            return response()->json([
                'success' => true,
                'data' => $produit,
                'message' => 'Statut modifié avec succès'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la modification du statut'
            ], 500);
        }
    }

    /**
     * Dernier prix de commande d'un produit (table prix_commande)
     */
    public function dernierPrixCommande($id)
    {
        try {
            $produit = Produit::findOrFail($id);
            $dernier = PrixCommande::dernierPrix($id);

            if ($dernier) {
                $data = [
                    'prix_commande' => (float) $dernier->prix_commande,
                    'id_devise' => $dernier->id_devise,
                    'date' => $dernier->date ? $dernier->date->format('Y-m-d') : null,
                    'origine' => $dernier->origine,
                ];
            } else {
                // Repli : aucun prix de commande -> dernier prix de l'historique
                $historique = $produit->getDernierPrixAchat();
                $data = $historique ? [
                    'prix_commande' => (float) $historique->prix_achat_ht,
                    'id_devise' => $historique->id_devise,
                    'date' => $historique->date_application ? $historique->date_application->format('Y-m-d') : null,
                    'origine' => 'historique',
                ] : null;
            }

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du prix',
            ], 500);
        }
    }
}