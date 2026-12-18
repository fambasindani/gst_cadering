<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuiviActiviteStock extends Model
{
    protected $table = 'suivi_activite_stock';

    protected $fillable = [
        'date_activite',
        'nb_entrees',
        'nb_sorties',
        'nb_mouvements',
        'a_alerte',
        'statut',
        'commentaire',
    ];

    protected $casts = [
        'date_activite' => 'date',
        'nb_entrees' => 'integer',
        'nb_sorties' => 'integer',
        'nb_mouvements' => 'integer',
        'a_alerte' => 'boolean',
    ];

    public function scopeAlertes($query)
    {
        return $query->where('a_alerte', true);
    }

    public function scopeEntre($query, ?string $dateDebut, ?string $dateFin)
    {
        if ($dateDebut) {
            $query->whereDate('date_activite', '>=', $dateDebut);
        }
        if ($dateFin) {
            $query->whereDate('date_activite', '<=', $dateFin);
        }
        return $query;
    }
}
