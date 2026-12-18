<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\SuiviActiviteStock;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VerifierActiviteStock extends Command
{
    protected $signature = 'stock:verifier-activite {--from=} {--to=} {--jours=}';
    protected $description = 'Détecte les jours sans mouvement de stock (entrée/sortie) et remplit la table de suivi';

    public function handle(): int
    {
        $jours = (int) ($this->option('jours') ?: 0);
        $from = $this->option('from') ? Carbon::parse($this->option('from')) : ($jours > 0 ? now()->subDays($jours) : now()->startOfMonth());
        $to = $this->option('to') ? Carbon::parse($this->option('to')) : now();

        // Comptage des mouvements (non supprimés) par jour
        $stats = DB::table('mouvement_stock')
            ->join('type_mouvement', 'type_mouvement.id', '=', 'mouvement_stock.id_type_mouvement')
            ->whereNull('mouvement_stock.deleted_at')
            ->whereBetween('mouvement_stock.date_mouvement', [$from->startOfDay(), $to->endOfDay()])
            ->selectRaw(
                'DATE(mouvement_stock.date_mouvement) as jour, ' .
                'SUM(CASE WHEN type_mouvement.sens = 1 THEN 1 ELSE 0 END) as entrees, ' .
                'SUM(CASE WHEN type_mouvement.sens = -1 THEN 1 ELSE 0 END) as sorties, ' .
                'COUNT(*) as total'
            )
            ->groupBy('jour')
            ->get()
            ->keyBy('jour');

        $nbJours = 0;
        $nbAlertes = 0;

        for ($d = $from->copy()->startOfDay(); $d->lte($to->startOfDay()); $d->addDay()) {
            $jour = $d->toDateString();
            $s = $stats->get($jour);
            $entrees = $s ? (int) $s->entrees : 0;
            $sorties = $s ? (int) $s->sorties : 0;
            $total = $s ? (int) $s->total : 0;
            $aAlerte = $total === 0;

            $suivi = SuiviActiviteStock::updateOrCreate(
                ['date_activite' => $jour],
                [
                    'nb_entrees' => $entrees,
                    'nb_sorties' => $sorties,
                    'nb_mouvements' => $total,
                    'a_alerte' => $aAlerte,
                ]
            );

            $nbJours++;
            if ($aAlerte) {
                $nbAlertes++;
                $this->notifierAlerte($suivi);
            }
        }

        $this->info("{$nbJours} jour(s) contrôlé(s) — {$nbAlertes} jour(s) sans mouvement (alerte).");
        return self::SUCCESS;
    }

    /**
     * Crée une notification (une seule fois par utilisateur et par jour) pour les utilisateurs
     * ayant la permission de voir les alertes d'activité.
     */
    private function notifierAlerte(SuiviActiviteStock $suivi): void
    {
        $dateFr = $suivi->date_activite ? $suivi->date_activite->format('d/m/Y') : '';
        $users = Utilisateur::actif()->get();

        foreach ($users as $user) {
            if (!$user->hasPermission('audit:alertes_activite:view')) {
                continue;
            }

            $existe = Notification::where('type', 'alerte_activite')
                ->where('id_utilisateur', $user->id)
                ->where('reference_type', SuiviActiviteStock::class)
                ->where('reference_id', $suivi->id)
                ->exists();
            if ($existe) {
                continue;
            }

            Notification::create([
                'type' => 'alerte_activite',
                'message' => "Aucun mouvement de stock le {$dateFr} (0 entrée, 0 sortie)",
                'id_utilisateur' => $user->id,
                'reference_type' => SuiviActiviteStock::class,
                'reference_id' => $suivi->id,
            ]);
        }
    }
}
