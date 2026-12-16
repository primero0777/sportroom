<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une ligne par salle cliente du SaaS, avec ses réglages
        Schema::create('salles', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('slug')->unique();                         // lien d'auto-inscription
            $table->string('adresse')->nullable();
            $table->string('telephone')->nullable();
            $table->string('whatsapp_gerant')->nullable();            // reçoit le résumé du soir
            $table->enum('statut_saas', ['essai', 'actif', 'suspendu'])->default('essai');
            $table->date('saas_fin')->nullable();
            $table->unsignedInteger('prix_saas_mensuel')->default(15000);
            $table->unsignedSmallInteger('delai_alerte_minutes')->default(60);
            $table->unsignedTinyInteger('remise_max_pourcent')->default(10);   // limite pour le caissier
            $table->boolean('paiement_partiel')->default(true);
            $table->unsignedTinyInteger('delai_solde_jours')->default(7);
            $table->boolean('parrainage_actif')->default(true);
            $table->boolean('resume_soir')->default(true);
            $table->boolean('relances_auto')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('salle_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->enum('role', ['super_admin', 'gerant', 'caissier', 'controleur'])->default('caissier')->after('name');
            $table->string('telephone')->nullable()->unique()->after('role');
            $table->string('email')->nullable()->change();
            $table->boolean('actif')->default(true);
        });

        Schema::create('adherents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->string('nom');
            $table->string('telephone');
            $table->string('photo_path')->nullable();
            $table->enum('statut', ['en_attente', 'valide'])->default('en_attente');
            $table->foreignId('valide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_le')->nullable();
            $table->enum('origine', ['caisse', 'auto'])->default('caisse');
            $table->foreignId('parrain_id')->nullable()->constrained('adherents')->nullOnDelete();
            $table->boolean('bonus_parrainage_donne')->default(false);
            $table->string('acces_token', 40)->unique();              // lien personnel vers son ticket
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['salle_id', 'telephone']);
        });

        Schema::create('formules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->string('nom');
            $table->enum('type', ['seance', 'carnet', 'semaine', 'mois', 'cours']);
            $table->unsignedInteger('prix');
            $table->unsignedSmallInteger('duree_jours')->default(1);
            $table->unsignedSmallInteger('nb_seances')->nullable();
            $table->boolean('une_entree_par_jour')->default(false);   // par défaut : entrées illimitées
            $table->dateTime('cours_debut')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // Une vente : formule + prix après remise. L'argent arrive par un ou plusieurs versements.
        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('adherent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('formule_id')->constrained();
            $table->unsignedInteger('prix');
            $table->unsignedInteger('remise')->default(0);
            $table->unsignedInteger('montant');                       // prix - remise
            $table->enum('origine', ['caisse', 'client', 'parrainage'])->default('caisse');
            $table->foreignId('vendu_par')->nullable()->constrained('users');
            $table->foreignId('annule_par')->nullable()->constrained('users');
            $table->timestamp('annule_le')->nullable();
            $table->string('motif_annulation')->nullable();
            $table->timestamps();
        });

        Schema::create('versements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paiement_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('montant');
            $table->enum('moyen', ['especes', 'flooz', 'tmoney', 'offert']);
            $table->enum('statut', ['en_attente', 'confirme', 'echoue'])->default('confirme');
            $table->foreignId('encaisse_par')->nullable()->constrained('users'); // null = payé par le client lui-même
            $table->string('telephone_paiement')->nullable();
            $table->string('identifier')->nullable()->unique();       // notre référence envoyée à PayGate
            $table->string('tx_reference')->nullable();               // référence PayGate
            $table->string('payment_reference')->nullable();          // référence Flooz / T-Money
            $table->timestamp('confirme_le')->nullable();
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paiement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('adherent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('formule_id')->constrained();
            $table->string('code', 6);                                // code court, contenu du QR imprimé
            $table->string('secret', 32);                             // clé du QR dynamique
            $table->dateTime('debut');
            $table->dateTime('fin');
            $table->dateTime('solde_limite')->nullable();             // date limite pour finir de payer
            $table->unsignedSmallInteger('seances_restantes')->nullable();
            $table->unsignedSmallInteger('jours_geles')->default(0);
            $table->boolean('annule')->default(false);
            $table->timestamps();
            $table->unique(['salle_id', 'code']);
        });

        Schema::create('presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->dateTime('scanne_le');
            $table->foreignId('scanne_par')->constrained('users');
            $table->enum('resultat', ['accepte', 'accepte_manuellement', 'refuse']);
            $table->string('motif')->nullable();
            $table->boolean('hors_ligne')->default(false);
            $table->uuid('uuid_local')->nullable()->unique();
            $table->timestamps();
            $table->index(['ticket_id', 'scanne_le']);
            $table->index(['salle_id', 'scanne_le']);
        });

        // Entrées gratuites (famille, amis, essai) : visibles au lieu d'être cachées
        Schema::create('entrees_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->string('nom');
            $table->string('motif');
            $table->foreignId('autorise_par')->constrained('users');
            $table->timestamps();
        });

        Schema::create('clotures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employe_id')->constrained('users');
            $table->date('jour');
            $table->unsignedInteger('montant_attendu');
            $table->unsignedInteger('montant_declare');
            $table->integer('ecart');
            $table->foreignId('cloture_par')->constrained('users');
            $table->timestamps();
            $table->unique(['salle_id', 'employe_id', 'jour']);
        });

        Schema::create('relances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['avant_fin', 'apres_fin']);
            $table->enum('canal', ['whatsapp_api', 'manuel']);
            $table->foreignId('envoye_par')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['ticket_id', 'type']);
        });

        Schema::create('abonnements_saas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('mois');
            $table->unsignedInteger('montant');
            $table->string('moyen')->default('especes');
            $table->foreignId('enregistre_par')->constrained('users');
            $table->timestamps();
        });

        Schema::create('journal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('details');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['salle_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['journal', 'abonnements_saas', 'relances', 'clotures', 'entrees_invites', 'presences', 'tickets', 'versements', 'paiements', 'formules', 'adherents'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('salle_id');
            $table->dropColumn(['role', 'telephone', 'actif']);
        });
        Schema::dropIfExists('salles');
    }
};
