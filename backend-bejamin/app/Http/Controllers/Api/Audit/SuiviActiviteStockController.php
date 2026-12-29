<?php

namespace App\Http\Controllers\Api\Audit;

use App\Http\Controllers\Controller;
use App\Models\SuiviActiviteStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SuiviActiviteStockController extends Controller
{
    /**
     * Synchronise la table suivi_activite_stock pour la période demandée
     * (même logique que la commande stock:verifier-activite).
     * Permet à la page de fonctionner même si le planificateur n'a pas encore tourné.
     */
    private function synchroniserPeriode(?string $dateDebut, ?string $dateFin): void
    {
        $debut = $dateDebut ? Carbon::parse($dateDebut) : now()->startOfMonth();
        $fin = $dateFin ? Carbon::parse($dateFin) : now();

        if ($fin->lt($debut)) {
            return;
        }

        // Sécurité : limiter à 2 ans pour éviter une boucle trop longue
        if ($debut->diffInDays($fin) > 731) {
            $debut = $fin->copy()->subDays(731);
        }

        $stats = DB::table('mouvement_stock')
            ->join('type_mouvement', 'type_mouvement.id', '=', 'mouvement_stock.id_type_mouvement')
            ->whereNull('mouvement_stock.deleted_at')
            ->whereBetween('mouvement_stock.date_mouvement', [$debut->copy()->startOfDay(), $fin->copy()->endOfDay()])
            ->selectRaw(
                'DATE(mouvement_stock.date_mouvement) as jour, ' .
                'SUM(CASE WHEN type_mouvement.sens = 1 THEN 1 ELSE 0 END) as entrees, ' .
                'SUM(CASE WHEN type_mouvement.sens = -1 THEN 1 ELSE 0 END) as sorties, ' .
                'COUNT(*) as total'
            )
            ->groupBy('jour')
            ->get()
            ->keyBy('jour');

        for ($d = $debut->copy()->startOfDay(); $d->lte($fin->copy()->startOfDay()); $d->addDay()) {
            $jour = $d->toDateString();
            $s = $stats->get($jour);
            $total = $s ? (int) $s->total : 0;

            SuiviActiviteStock::updateOrCreate(
                ['date_activite' => $jour],
                [
                    'nb_entrees' => $s ? (int) $s->entrees : 0,
                    'nb_sorties' => $s ? (int) $s->sorties : 0,
                    'nb_mouvements' => $total,
                    'a_alerte' => $total === 0,
                ]
            );
        }
    }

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

            $this->synchroniserPeriode($dateDebut, $dateFin);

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

            $this->synchroniserPeriode($dateDebut, $dateFin);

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
