<?php

namespace App\Http\Controllers\Api\Audit;

use App\Http\Controllers\Controller;
use App\Models\SuiviActiviteStock;
use Illuminate\Http\Request;

class SuiviActiviteStockController extends Controller
{
    /**
     * Liste des jours suivis (alertes + activité), filtrable par intervalle de date.
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->input('per_page', 15);
            $search = $request->input('search');
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');
            $alerteUniquement = $request->input('alertes', '1'); // '1' = uniquement les jours sans mouvement

            $query = SuiviActiviteStock::query();

            if ($alerteUniquement === '1') {
                $query->where('a_alerte', true);
            }

            if ($dateDebut) {
                $query->whereDate('date_activite', '>=', $dateDebut);
            }
            if ($dateFin) {
                $query->whereDate('date_activite', '<=', $dateFin);
            }

            $data = $query->orderBy('date_activite', 'desc')->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $data,
                'message' => 'Alertes d\'activité récupérées avec succès',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des alertes',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Statistiques des alertes (total, nouveaux, vus, résolus).
     */
    public function statistiques(Request $request)
    {
        try {
            $dateDebut = $request->input('date_debut');
            $dateFin = $request->input('date_fin');

            $query = SuiviActiviteStock::query()->where('a_alerte', true);
            if ($dateDebut) {
                $query->whereDate('date_activite', '>=', $dateDebut);
            }
            if ($dateFin) {
                $query->whereDate('date_activite', '<=', $dateFin);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'total_alertes' => (clone $query)->count(),
                    'nouveaux' => (clone $query)->where('statut', 'NOUVEAU')->count(),
                    'vus' => (clone $query)->where('statut', 'VU')->count(),
                    'resolus' => (clone $query)->where('statut', 'RESOLU')->count(),
                ],
                'message' => 'Statistiques récupérées avec succès',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des statistiques',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Export CSV des alertes d'activité (lisible par Excel).
     */
    public function export(Request $request)
    {
        try {
            $query = SuiviActiviteStock::query();
            if ($request->input('alertes', '1') === '1') {
                $query->where('a_alerte', true);
            }
            if ($dateDebut = $request->input('date_debut')) {
                $query->whereDate('date_activite', '>=', $dateDebut);
            }
            if ($dateFin = $request->input('date_fin')) {
                $query->whereDate('date_activite', '<=', $dateFin);
            }

            $alertes = $query->orderBy('date_activite', 'desc')->get();

            $filename = 'alertes_activite_' . now()->format('Y-m-d') . '.csv';

            return response()->streamDownload(function () use ($alertes) {
                $handle = fopen('php://output', 'w');
                fwrite($handle, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel

                fputcsv($handle, ['Date', 'Entrées', 'Sorties', 'Mouvements', 'Statut'], ';');

                foreach ($alertes as $a) {
                    fputcsv($handle, [
                        $a->date_activite ? $a->date_activite->format('d/m/Y') : '',
                        $a->nb_entrees,
                        $a->nb_sorties,
                        $a->nb_mouvements,
                        $a->statut,
                    ], ';');
                }

                fclose($handle);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'export des alertes',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Change le statut d'une alerte (VU / RESOLU).
     */
    public function updateStatut(Request $request, $id)
    {
        try {
            $validated = $request->validate([
                'statut' => 'required|in:NOUVEAU,VU,RESOLU',
            ]);

            $alerte = SuiviActiviteStock::findOrFail($id);
            $alerte->update(['statut' => $validated['statut']]);

            return response()->json([
                'success' => true,
                'data' => $alerte,
                'message' => 'Statut mis à jour avec succès',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour du statut',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
