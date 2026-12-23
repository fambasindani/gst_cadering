<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Validation des produits : nouveaux/modifiés => EN ATTENTE,
     * produits existants => VALIDÉ.
     */
    public function up(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            $table->enum('statut_validation', ['EN ATTENTE', 'VALIDÉ', 'REJETÉ'])
                ->default('EN ATTENTE')
                ->after('actif');
            $table->foreignId('valide_par')
                ->nullable()
                ->after('statut_validation')
                ->constrained('utilisateurs')
                ->nullOnDelete();
            $table->dateTime('date_validation')->nullable()->after('valide_par');
            $table->index('statut_validation');
        });

        // Les produits déjà existants restent utilisables
        DB::table('produits')->where('statut_validation', 'EN ATTENTE')
            ->update(['statut_validation' => 'VALIDÉ']);

        // Permission de validation
        DB::table('permissions')->updateOrInsert(
            ['code' => 'config:produits:validate'],
            ['nom' => 'Valider un produit', 'actif' => true]
        );

        $permissionId = DB::table('permissions')->where('code', 'config:produits:validate')->value('id');
        if ($permissionId) {
            $roleIds = DB::table('roles')
                ->whereRaw("LOWER(TRIM(nom)) IN ('admin', 'super admin', 'super_admin', 'administrateur')")
                ->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_permission')->updateOrInsert(
                    ['id_role' => $roleId, 'id_permission' => $permissionId],
                    []
                );
            }
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('code', 'config:produits:validate')->value('id');
        if ($permissionId) {
            DB::table('role_permission')->where('id_permission', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        Schema::table('produits', function (Blueprint $table) {
            $table->dropForeign(['valide_par']);
            $table->dropIndex(['statut_validation']);
            $table->dropColumn(['statut_validation', 'valide_par', 'date_validation']);
        });
    }
};
