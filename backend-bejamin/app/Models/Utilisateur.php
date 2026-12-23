<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Utilisateur extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    protected $table = 'utilisateurs';

    protected $fillable = [
        'nom',
        'prenom',
        'email',
        'mot_de_passe_hash',
        'id_role',
        'id_magasin',
        'id_departement',
        'actif',
        'derniere_connexion'
    ];

    protected $hidden = [
        'mot_de_passe_hash',
        'remember_token',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'derniere_connexion' => 'datetime',
    ];

    protected $appends = ['full_name'];

    // Authentification
    public function getAuthPassword()
    {
        return $this->mot_de_passe_hash;
    }

    // Relations
    public function role()
    {
        return $this->belongsTo(Role::class, 'id_role');
    }

    public function magasin()
    {
        return $this->belongsTo(Magasin::class, 'id_magasin');
    }

    public function departement()
    {
        return $this->belongsTo(Departement::class, 'id_departement');
    }

    // Scopes
    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }

    public function scopeSearch($query, $search)
    {
        return $query->where('nom', 'LIKE', "%{$search}%")
                     ->orWhere('prenom', 'LIKE', "%{$search}%")
                     ->orWhere('email', 'LIKE', "%{$search}%");
    }

    public function scopeByMagasin($query, $magasinId)
    {
        return $query->where('id_magasin', $magasinId);
    }

    public function scopeByDepartement($query, $departementId)
    {
        return $query->where('id_departement', $departementId);
    }

    // Permissions
    public function hasPermission($permissionCode)
    {
        if (!$this->role) {
            return false;
        }
        return $this->role->hasPermission($permissionCode);
    }

    public function hasRole($roleNom)
    {
        if (!$this->role) {
            return false;
        }

        $roleActuel = strtoupper(trim((string) $this->role->nom));
        $roleDemande = strtoupper(trim((string) $roleNom));

        if ($roleActuel === $roleDemande) {
            return true;
        }

        // « ADMIN » englobe les variantes réelles du rôle administrateur
        if (in_array($roleDemande, ['ADMIN', 'ADMINISTRATEUR'], true)) {
            return in_array($roleActuel, ['ADMIN', 'SUPER ADMIN', 'SUPER_ADMIN', 'ADMINISTRATEUR'], true);
        }

        return false;
    }

    // Nom complet
    public function getFullNameAttribute()
    {
        return trim($this->prenom . ' ' . $this->nom);
    }
}