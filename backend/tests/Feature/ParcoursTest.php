<?php

namespace Tests\Feature;

use App\Models\Adherent;
use App\Models\Formule;
use App\Models\Paiement;
use App\Models\Presence;
use App\Models\Salle;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Versement;
use App\Services\QrDynamique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Parcours complets de l'application, de l'inscription au scan,
 * avec les règles d'argent, les rôles et l'isolation entre salles.
 */
class ParcoursTest extends TestCase
{
    use RefreshDatabase;

    private Salle $salle;
    private User $gerant;
    private User $caissier;
    private User $controleur;
    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['salle.paygate_key' => null, 'salle.whatsapp_token' => null]);

        [$this->salle, $this->gerant, $this->caissier, $this->controleur] = $this->creerSalle('Salle Test', '9100');
        foreach ([['seance', 'seance', 1000, 1, null, false], ['carnet', 'carnet', 8000, 60, 3, false], ['semaine', 'semaine', 2500, 7, null, false],
            ['mois', 'mois', 7000, 30, null, false], ['mois1j', 'mois', 6000, 30, null, true]] as [$k, $type, $prix, $jours, $n, $lim]) {
            $this->f[$k] = Formule::create(['salle_id' => $this->salle->id, 'nom' => ucfirst($k), 'type' => $type, 'prix' => $prix,
                'duree_jours' => $jours, 'nb_seances' => $n, 'une_entree_par_jour' => $lim]);
        }
    }

    // ---------- outils ----------

    private function creerSalle(string $nom, string $prefixe): array
    {
        $salle = Salle::create(['nom' => $nom, 'slug' => str($nom)->slug().'-'.$prefixe, 'saas_fin' => today()->addDays(30)]);
        $u = fn ($role, $n) => User::create(['salle_id' => $salle->id, 'name' => ucfirst($role), 'role' => $role, 'telephone' => $prefixe.$n, 'password' => 'secret12']);

        return [$salle, $u('gerant', '0001'), $u('caissier', '0002'), $u('controleur', '0003')];
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('photo.jpg', 320, 320);
    }

    private function inscrire(string $nom = 'Kossi Amedome', string $tel = '90112233', array $plus = []): array
    {
        Sanctum::actingAs($this->caissier);

        return $this->post('/api/adherents', ['nom' => $nom, 'telephone' => $tel, 'photo' => $this->photo()] + $plus, ['Accept' => 'application/json'])
            ->assertCreated()->json();
    }

    private function vendre(int $adherentId, string $formule, array $plus = [], ?User $par = null)
    {
        Sanctum::actingAs($par ?? $this->caissier);

        return $this->postJson('/api/paiements', $plus + ['adherent_id' => $adherentId, 'formule_id' => $this->f[$formule]->id, 'moyen' => 'especes']);
    }

    private function scanner(string $code)
    {
        Sanctum::actingAs($this->controleur);

        return $this->postJson('/api/scan', ['code' => $code])->assertOk();
    }

    // ---------- connexion ----------

    public function test_connexion_par_telephone(): void
    {
        $this->postJson('/api/login', ['telephone' => '9100 0002', 'password' => 'secret12'])->assertOk()->assertJsonStructure(['token', 'user' => ['salle']]);
        $this->postJson('/api/login', ['telephone' => '91000002', 'password' => 'mauvais'])->assertStatus(422);

        $this->caissier->update(['actif' => false]);
        $this->postJson('/api/login', ['telephone' => '91000002', 'password' => 'secret12'])->assertStatus(422);
    }

    public function test_un_jeton_permet_d_utiliser_l_api(): void
    {
        $token = $this->postJson('/api/login', ['telephone' => '91000002', 'password' => 'secret12'])->json('token');
        $this->withToken($token)->getJson('/api/moi')->assertOk()->assertJsonPath('role', 'caissier');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/formules', ['Authorization' => 'Bearer faux'])->assertUnauthorized();
    }

    // ---------- inscription ----------

    public function test_inscription_par_le_caissier_valide_la_photo(): void
    {
        $a = $this->inscrire();
        $this->assertSame('valide', $a['statut']);
        $this->assertNotNull($a['photo_url']);
        $this->assertArrayNotHasKey('acces_token', $a);
        Storage::disk('public')->assertExists(Adherent::withoutGlobalScopes()->find($a['id'])->photo_path);

        $this->post('/api/adherents', ['nom' => 'Autre', 'telephone' => '90 11 22 33', 'photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('telephone');
    }

    public function test_la_photo_est_obligatoire(): void
    {
        Sanctum::actingAs($this->caissier);
        $this->postJson('/api/adherents', ['nom' => 'Sans Photo', 'telephone' => '90000099'])->assertStatus(422)->assertJsonValidationErrors('photo');
    }

    public function test_auto_inscription_reste_en_attente_jusqu_a_la_caisse(): void
    {
        $this->getJson("/api/inscription/{$this->salle->slug}")->assertOk()->assertJsonPath('nom', 'Salle Test');
        $r = $this->post("/api/inscription/{$this->salle->slug}", ['nom' => 'Ama Dossou', 'telephone' => '91445566', 'photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonStructure(['message', 'lien_client']);
        $a = Adherent::withoutGlobalScopes()->where('telephone', '91445566')->first();
        $this->assertSame('en_attente', $a->statut);

        $this->vendre($a->id, 'mois')->assertStatus(422);
        Sanctum::actingAs($this->caissier);
        $this->postJson("/api/adherents/{$a->id}/valider")->assertOk()->assertJsonPath('statut', 'valide');
        $this->vendre($a->id, 'mois')->assertCreated();

        $this->post("/api/inscription/{$this->salle->slug}", ['nom' => 'Ama', 'telephone' => '91445566', 'photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_reprise_de_photo(): void
    {
        $a = $this->inscrire();
        $ancien = Adherent::withoutGlobalScopes()->find($a['id'])->photo_path;
        $this->post("/api/adherents/{$a['id']}/photo", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($ancien);
    }

    // ---------- vente et scan ----------

    public function test_vente_en_especes_puis_entree_verte(): void
    {
        $a = $this->inscrire();
        $r = $this->vendre($a['id'], 'mois')->assertCreated()->json();
        $this->assertSame('confirme', $r['versement']['statut']);
        $this->assertSame(0, $r['solde']);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $r['ticket']['code']);
        $this->assertStringContainsString('wa.me/22890112233', $r['whatsapp']['lien']);
        $this->assertNotEmpty($r['ticket']['secret']);

        $s = $this->scanner($r['ticket']['code'])->json();
        $this->assertSame('ok', $s['statut']);
        $this->assertSame('Kossi Amedome', $s['ticket']['adherent']['nom']);
        $this->assertArrayNotHasKey('secret', $s['ticket']);
        $this->assertSame(1, Presence::withoutGlobalScopes()->where('resultat', 'accepte')->count());
    }

    public function test_entrees_illimitees_mais_alerte_si_scans_rapproches(): void
    {
        $a = $this->inscrire();
        $code = $this->vendre($a['id'], 'mois')->json('ticket.code');
        $this->scanner($code)->assertJsonPath('statut', 'ok');

        $s = $this->scanner($code)->assertJsonPath('statut', 'alert')->json();
        Sanctum::actingAs($this->controleur);
        $this->postJson("/api/scan/{$s['ticket']['id']}/decision", ['accepter' => true])->assertOk();
        $this->assertSame(1, Presence::withoutGlobalScopes()->where('resultat', 'accepte_manuellement')->count());

        $this->travel(3)->hours();
        $this->scanner($code)->assertJsonPath('statut', 'ok');
    }

    public function test_option_une_entree_par_jour(): void
    {
        $a = $this->inscrire();
        $code = $this->vendre($a['id'], 'mois1j')->json('ticket.code');
        $this->scanner($code)->assertJsonPath('statut', 'ok');
        $this->travel(2)->hours();
        $this->scanner($code)->assertJsonPath('statut', 'bad');
    }

    public function test_seance_unique_et_carnet(): void
    {
        $a = $this->inscrire();
        $seance = $this->vendre($a['id'], 'seance')->json('ticket.code');
        $this->scanner($seance)->assertJsonPath('statut', 'ok');
        $this->scanner($seance)->assertJsonPath('statut', 'bad');

        $carnet = $this->vendre($a['id'], 'carnet')->json('ticket.code');
        $this->scanner($carnet)->assertJsonPath('statut', 'ok');     // 3 séances : il en restera 2
        $this->scanner($carnet)->assertJsonPath('statut', 'warn');
        $this->scanner($carnet)->assertJsonPath('statut', 'warn');
        $this->scanner($carnet)->assertJsonPath('statut', 'bad');
        $this->assertSame(0, Ticket::withoutGlobalScopes()->where('code', $carnet)->value('seances_restantes'));
    }

    public function test_abonnement_expire_et_code_inconnu(): void
    {
        $a = $this->inscrire();
        $code = $this->vendre($a['id'], 'semaine')->json('ticket.code');
        $this->travel(6)->days();
        $this->scanner($code)->assertJsonPath('statut', 'warn');
        $this->travel(2)->days();
        $this->scanner($code)->assertJsonPath('statut', 'bad');
        $this->scanner('ZZZZZZ')->assertJsonPath('statut', 'bad')->assertJsonPath('ticket', null);
        $this->scanner('n\'importe quoi')->assertJsonPath('statut', 'bad');
    }

    public function test_qr_dynamique_et_capture_d_ecran(): void
    {
        $a = $this->inscrire();
        $r = $this->vendre($a['id'], 'mois')->json('ticket');
        $this->scanner(QrDynamique::contenu($r['code'], $r['secret']))->assertJsonPath('statut', 'ok');

        $this->travel(2)->hours();
        $this->scanner(QrDynamique::contenu($r['code'], $r['secret'], time() - 300))->assertJsonPath('statut', 'bad');
        $this->scanner(QrDynamique::contenu($r['code'], 'mauvais-secret'))->assertJsonPath('statut', 'bad');
    }

    public function test_renouvellement_avant_la_fin_s_ajoute_a_la_suite(): void
    {
        $a = $this->inscrire();
        $t1 = $this->vendre($a['id'], 'mois')->json('ticket');
        $this->travel(25)->days();
        $t2 = $this->vendre($a['id'], 'mois')->json('ticket');
        $this->assertEqualsWithDelta(strtotime($t1['fin']) + 30 * 86400, strtotime($t2['fin']), 5);
    }

    // ---------- remises et paiement en plusieurs fois ----------

    public function test_remise_plafonnee_pour_le_caissier(): void
    {
        $a = $this->inscrire();
        $this->vendre($a['id'], 'mois', ['remise' => 1500])->assertStatus(422);       // > 10 % de 7000
        $this->vendre($a['id'], 'mois', ['remise' => 700])->assertCreated()->assertJsonPath('paiement.montant', 6300);
        $this->vendre($a['id'], 'mois', ['remise' => 3000], $this->gerant)->assertCreated()->assertJsonPath('paiement.montant', 4000);
    }

    public function test_paiement_en_deux_fois(): void
    {
        $a = $this->inscrire();
        $r = $this->vendre($a['id'], 'mois', ['montant_verse' => 4000])->assertCreated()->json();
        $this->assertSame(3000, $r['solde']);
        $this->assertNotNull($r['ticket']['solde_limite']);

        $this->scanner($r['ticket']['code'])->assertJsonPath('statut', 'warn');
        $this->travel(8)->days();
        $this->scanner($r['ticket']['code'])->assertJsonPath('statut', 'bad');

        Sanctum::actingAs($this->caissier);
        $this->postJson("/api/paiements/{$r['paiement']['id']}/versements", ['montant' => 5000, 'moyen' => 'especes'])
            ->assertOk()->assertJsonPath('solde', 0)->assertJsonPath('versement.montant', 3000);
        $this->assertNull(Ticket::withoutGlobalScopes()->find($r['ticket']['id'])->solde_limite);
        $this->scanner($r['ticket']['code'])->assertJsonPath('statut', 'ok');

        Sanctum::actingAs($this->caissier);
        $this->postJson("/api/paiements/{$r['paiement']['id']}/versements", ['montant' => 100, 'moyen' => 'especes'])->assertStatus(422);
    }

    public function test_paiement_partiel_desactive_par_le_gerant(): void
    {
        $this->salle->update(['paiement_partiel' => false]);
        $a = $this->inscrire();
        $this->vendre($a['id'], 'mois', ['montant_verse' => 4000])->assertStatus(422);
    }

    // ---------- Mobile Money (mode simulation) ----------

    public function test_mobile_money_ticket_cree_apres_confirmation(): void
    {
        $a = $this->inscrire();
        $r = $this->vendre($a['id'], 'mois', ['moyen' => 'flooz', 'telephone_paiement' => '96 11 22 33'])->assertCreated()->json();
        $this->assertSame('en_attente', $r['versement']['statut']);
        $this->assertNull($r['ticket']);
        $this->assertSame(0, Ticket::withoutGlobalScopes()->count());

        Sanctum::actingAs($this->caissier);
        $this->getJson("/api/versements/{$r['versement']['id']}")->assertJsonPath('versement.statut', 'en_attente');
        $this->travel(20)->seconds();
        $this->getJson("/api/versements/{$r['versement']['id']}")->assertJsonPath('versement.statut', 'confirme')->assertJsonStructure(['ticket' => ['code']]);
        $this->assertSame(1, Ticket::withoutGlobalScopes()->count());

        $this->getJson("/api/versements/{$r['versement']['id']}")->assertOk();
        $this->assertSame(1, Ticket::withoutGlobalScopes()->count());
    }

    public function test_mobile_money_exige_un_numero(): void
    {
        $a = $this->inscrire();
        $this->vendre($a['id'], 'mois', ['moyen' => 'tmoney'])->assertStatus(422);
    }

    public function test_callback_paygate_et_verification_planifiee(): void
    {
        $a = $this->inscrire();
        $r = $this->vendre($a['id'], 'mois', ['moyen' => 'tmoney', 'telephone_paiement' => '90112233'])->json();
        $identifier = Versement::withoutGlobalScopes()->find($r['versement']['id'])->identifier;

        $this->postJson('/api/paygate/callback', ['identifier' => $identifier])->assertOk();
        $this->assertSame('en_attente', Versement::withoutGlobalScopes()->find($r['versement']['id'])->statut);

        $this->travel(20)->seconds();
        $this->postJson('/api/paygate/callback', ['identifier' => $identifier])->assertOk();
        $this->assertSame('confirme', Versement::withoutGlobalScopes()->find($r['versement']['id'])->statut);
        $this->postJson('/api/paygate/callback', ['identifier' => 'inconnu'])->assertOk();

        $r2 = $this->vendre($a['id'], 'semaine', ['moyen' => 'flooz', 'telephone_paiement' => '90112233'])->json();
        $this->travel(20)->seconds();
        $this->artisan('salle:verifier-paiements')->assertSuccessful();
        $this->assertSame('confirme', Versement::withoutGlobalScopes()->find($r2['versement']['id'])->statut);
    }

    // ---------- espace adhérent ----------

    public function test_espace_client_et_renouvellement_en_ligne(): void
    {
        $a = $this->inscrire();
        $this->vendre($a['id'], 'mois');
        $token = Adherent::withoutGlobalScopes()->find($a['id'])->acces_token;
        $this->app['auth']->forgetGuards();

        $d = $this->getJson("/api/client/{$token}")->assertOk()->json();
        $this->assertCount(1, $d['tickets']);
        $this->assertNotEmpty($d['tickets'][0]['secret']);
        $this->assertNotEmpty($d['formules']);
        $this->getJson('/api/client/mauvais-jeton')->assertNotFound();

        $v = $this->postJson("/api/client/{$token}/renouveler", ['formule_id' => $this->f['mois']->id, 'moyen' => 'flooz', 'telephone_paiement' => '90112233'])
            ->assertCreated()->json();
        $this->getJson("/api/client/{$token}/versements/{$v['versement_id']}")->assertJsonPath('statut', 'en_attente');
        $this->travel(20)->seconds();
        $this->getJson("/api/client/{$token}/versements/{$v['versement_id']}")->assertJsonPath('statut', 'confirme');
        $this->assertCount(2, $this->getJson("/api/client/{$token}")->json('tickets'));
        $this->assertSame('client', Paiement::withoutGlobalScopes()->latest('id')->value('origine'));
    }

    public function test_espace_client_refuse_un_adherent_non_valide(): void
    {
        $this->post("/api/inscription/{$this->salle->slug}", ['nom' => 'Ama', 'telephone' => '91445566', 'photo' => $this->photo()], ['Accept' => 'application/json']);
        $a = Adherent::withoutGlobalScopes()->where('telephone', '91445566')->first();
        $this->postJson("/api/client/{$a->acces_token}/renouveler", ['formule_id' => $this->f['mois']->id, 'moyen' => 'flooz', 'telephone_paiement' => '91445566'])
            ->assertStatus(422);
    }

    // ---------- parrainage ----------

    public function test_parrainage_offre_une_seance_au_parrain(): void
    {
        $parrain = $this->inscrire('Kossi Parrain', '90112233');
        $filleul = $this->inscrire('Edem Filleul', '98223344', ['parrain_telephone' => '90 11 22 33']);
        $this->assertSame($parrain['id'], Adherent::withoutGlobalScopes()->find($filleul['id'])->parrain_id);

        $this->vendre($filleul['id'], 'mois')->assertCreated();
        $offert = Ticket::withoutGlobalScopes()->where('adherent_id', $parrain['id'])->first();
        $this->assertNotNull($offert);
        $this->assertSame('seance', $offert->formule->type);
        $this->assertTrue($offert->fin->gt(now()->addDays(20)));

        $this->vendre($filleul['id'], 'mois');
        $this->assertSame(1, Ticket::withoutGlobalScopes()->where('adherent_id', $parrain['id'])->count());

        Sanctum::actingAs($this->gerant);
        $recettes = $this->getJson('/api/gerant/tableau')->json('recettes');
        $this->assertSame(14000, $recettes);
    }

    // ---------- rôles et isolation ----------

    public function test_chaque_role_reste_a_sa_place(): void
    {
        $a = $this->inscrire();
        Sanctum::actingAs($this->controleur);
        $this->postJson('/api/paiements', ['adherent_id' => $a['id'], 'formule_id' => $this->f['mois']->id, 'moyen' => 'especes'])->assertForbidden();
        Sanctum::actingAs($this->caissier);
        $this->getJson('/api/gerant/tableau')->assertForbidden();
        $this->postJson('/api/formules', ['nom' => 'X', 'type' => 'mois', 'prix' => 1])->assertForbidden();
        $this->getJson('/api/admin/salles')->assertForbidden();
        Sanctum::actingAs($this->gerant);
        $this->postJson('/api/scan', ['code' => 'AAAAAA'])->assertOk();
        $this->getJson('/api/admin/salles')->assertForbidden();
    }

    public function test_une_salle_ne_voit_jamais_les_donnees_d_une_autre(): void
    {
        $a = $this->inscrire();
        $code = $this->vendre($a['id'], 'mois')->json('ticket.code');
        [, , $caissierB, $controleurB] = $this->creerSalle('Salle B', '9200');

        Sanctum::actingAs($caissierB);
        $this->getJson('/api/adherents?q=Kossi')->assertOk()->assertJsonCount(0);
        $this->getJson("/api/adherents/{$a['id']}")->assertNotFound();
        $this->getJson('/api/formules')->assertOk()->assertJsonCount(0);
        $this->postJson('/api/paiements', ['adherent_id' => $a['id'], 'formule_id' => $this->f['mois']->id, 'moyen' => 'especes'])->assertNotFound();
        Sanctum::actingAs($controleurB);
        $this->postJson('/api/scan', ['code' => $code])->assertJsonPath('statut', 'bad')->assertJsonPath('ticket', null);
        $this->getJson('/api/scan/cache')->assertJsonCount(0, 'tickets');

        $b = Adherent::create(['salle_id' => Salle::where('nom', 'Salle B')->value('id'), 'nom' => 'Meme Tel', 'telephone' => '90112233', 'statut' => 'valide']);
        $this->assertNotNull($b->id);
    }

    // ---------- gérant ----------

    public function test_annulation_reservee_au_gerant(): void
    {
        $a = $this->inscrire();
        $r = $this->vendre($a['id'], 'mois')->json();
        Sanctum::actingAs($this->caissier);
        $this->postJson("/api/paiements/{$r['paiement']['id']}/annuler", ['motif' => 'erreur'])->assertForbidden();
        Sanctum::actingAs($this->gerant);
        $this->postJson("/api/paiements/{$r['paiement']['id']}/annuler", ['motif' => 'Erreur de formule'])->assertOk();
        $this->scanner($r['ticket']['code'])->assertJsonPath('statut', 'bad');
        Sanctum::actingAs($this->gerant);
        $this->assertSame(0, $this->getJson('/api/gerant/tableau')->json('recettes'));
    }

    public function test_gel_et_delai_de_solde(): void
    {
        $a = $this->inscrire();
        $r = $this->vendre($a['id'], 'mois', ['montant_verse' => 2000])->json();
        Sanctum::actingAs($this->gerant);
        $this->postJson("/api/tickets/{$r['ticket']['id']}/geler", ['jours' => 10, 'motif' => 'Voyage'])->assertOk()->assertJsonPath('jours_geles', 10);
        $this->assertEqualsWithDelta(strtotime($r['ticket']['fin']) + 10 * 86400, Ticket::withoutGlobalScopes()->find($r['ticket']['id'])->fin->timestamp, 5);
        $avant = Ticket::withoutGlobalScopes()->find($r['ticket']['id'])->solde_limite;
        $this->postJson("/api/tickets/{$r['ticket']['id']}/delai-solde", ['jours' => 5])->assertOk();
        $this->assertTrue(Ticket::withoutGlobalScopes()->find($r['ticket']['id'])->solde_limite->gt($avant));
    }

    public function test_cloture_de_caisse(): void
    {
        $a = $this->inscrire();
        $this->vendre($a['id'], 'mois');
        $this->vendre($a['id'], 'semaine');
        $this->vendre($a['id'], 'seance', ['moyen' => 'flooz', 'telephone_paiement' => '90112233']);

        Sanctum::actingAs($this->gerant);
        $t = $this->getJson('/api/gerant/tableau')->assertOk()->json();
        $this->assertSame(9500, $t['caisse'][0]['especes_attendues']);
        $c = $this->postJson('/api/gerant/cloture', ['employe_id' => $this->caissier->id, 'montant_declare' => 9000])->assertSuccessful()->json();
        $this->assertSame(-500, $c['ecart']);
        $this->assertSame(-500, (int) $this->getJson('/api/gerant/tableau')->json('ecarts'));
    }

    public function test_ecrans_du_gerant(): void
    {
        $a = $this->inscrire();
        $code = $this->vendre($a['id'], 'semaine')->json('ticket.code');
        $this->scanner($code);
        Sanctum::actingAs($this->controleur);
        $this->postJson('/api/scan/invite', ['nom' => 'Frère du gérant', 'motif' => 'Famille'])->assertCreated();

        Sanctum::actingAs($this->gerant);
        $this->getJson('/api/gerant/tableau')->assertOk()->assertJsonStructure(['recettes', 'entrees', 'invites', 'caisse', 'soldes_dus', 'resume' => ['texte']])
            ->assertJsonPath('invites', 1)->assertJsonPath('entrees', 1);
        $this->getJson('/api/gerant/stats?jours=30')->assertOk()->assertJsonStructure(['par_heure', 'par_jour', 'recettes', 'inactifs', 'renouvellement']);
        $this->getJson('/api/gerant/journal')->assertOk();
        $this->getJson('/api/gerant/paiements')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/gerant/invites')->assertOk()->assertJsonCount(1);
        $this->getJson("/api/adherents/{$a['id']}")->assertOk()->assertJsonStructure(['tickets', 'paiements', 'presences', 'lien_client']);

        $this->travel(6)->days();
        $rel = $this->getJson('/api/gerant/relances')->assertOk()->json();
        $this->assertCount(1, $rel);
        $this->assertStringContainsString('wa.me/', $rel[0]['lien']);
        $this->postJson("/api/gerant/relances/{$rel[0]['ticket_id']}")->assertOk();
        $this->assertTrue($this->getJson('/api/gerant/relances')->json('0.deja_relance'));

        $this->getJson('/api/gerant/reglages')->assertOk();
        $this->patchJson('/api/gerant/reglages', ['remise_max_pourcent' => 50, 'whatsapp_gerant' => '90000001'])->assertOk();
        $this->assertSame(50, $this->salle->fresh()->remise_max_pourcent);
        $this->assertNotNull($this->getJson('/api/gerant/tableau')->json('resume.lien'));
    }

    public function test_formules_et_equipe(): void
    {
        Sanctum::actingAs($this->gerant);
        $f = $this->postJson('/api/formules', ['nom' => 'Carnet 5', 'type' => 'carnet', 'prix' => 4500, 'nb_seances' => 5])->assertCreated()->json();
        $this->assertSame(60, $f['duree_jours']);
        $this->postJson('/api/formules', ['nom' => 'Zumba', 'type' => 'cours', 'prix' => 1500])->assertStatus(422);
        $this->postJson('/api/formules', ['nom' => 'Zumba', 'type' => 'cours', 'prix' => 1500, 'cours_debut' => now()->addDays(2)->toDateTimeString()])->assertCreated();
        $this->patchJson("/api/formules/{$f['id']}", ['active' => false])->assertOk();
        $this->assertFalse(collect($this->getJson('/api/formules')->json())->contains('id', $f['id']));

        $e = $this->postJson('/api/employes', ['name' => 'Yao', 'telephone' => '91000009', 'role' => 'controleur', 'password' => 'secret12'])->assertCreated()->json();
        $this->postJson('/api/employes', ['name' => 'Boss', 'telephone' => '91000010', 'role' => 'gerant', 'password' => 'secret12'])->assertStatus(422);
        $this->assertCount(4, $this->getJson('/api/employes')->json());
        $this->patchJson("/api/employes/{$e['id']}", ['actif' => false])->assertOk();
        $this->postJson('/api/login', ['telephone' => '91000009', 'password' => 'secret12'])->assertStatus(422);
        $this->patchJson("/api/employes/{$this->gerant->id}", ['actif' => false])->assertForbidden();
    }

    public function test_cours_special_valable_seulement_le_jour_du_cours(): void
    {
        $cours = Formule::create(['salle_id' => $this->salle->id, 'nom' => 'Zumba', 'type' => 'cours', 'prix' => 1500, 'cours_debut' => now()->addDays(2)->setTime(18, 0)]);
        $this->f['cours'] = $cours;
        $a = $this->inscrire();
        $code = $this->vendre($a['id'], 'cours')->json('ticket.code');
        $this->scanner($code)->assertJsonPath('statut', 'bad');
        $this->travel(2)->days();
        $this->scanner($code)->assertJsonPath('statut', 'ok');
        $this->scanner($code)->assertJsonPath('statut', 'bad');
    }

    // ---------- hors ligne ----------

    public function test_cache_et_synchronisation_hors_ligne(): void
    {
        $a = $this->inscrire();
        $code = $this->vendre($a['id'], 'carnet')->json('ticket.code');
        Sanctum::actingAs($this->controleur);
        $cache = $this->getJson('/api/scan/cache')->assertOk()->json();
        $this->assertSame($code, $cache['tickets'][0]['code']);
        $this->assertNotEmpty($cache['tickets'][0]['secret']);

        $uuid = (string) str()->uuid();
        $p = ['presences' => [['uuid' => $uuid, 'code' => $code, 'scanne_le' => now()->subMinutes(10)->toDateTimeString(), 'resultat' => 'accepte']]];
        $this->postJson('/api/scan/sync', $p)->assertJsonPath('synchronises', 1);
        $this->postJson('/api/scan/sync', $p)->assertJsonPath('synchronises', 0);
        $this->assertSame(2, Ticket::withoutGlobalScopes()->where('code', $code)->value('seances_restantes'));
        $this->assertTrue(Presence::withoutGlobalScopes()->first()->hors_ligne);
    }

    // ---------- super admin et abonnement SaaS ----------

    public function test_super_admin_cree_une_salle_et_gere_l_abonnement(): void
    {
        $admin = User::create(['name' => 'NT & Co', 'role' => 'super_admin', 'telephone' => '90000000', 'password' => 'secret12']);
        Sanctum::actingAs($admin);
        $s = $this->postJson('/api/admin/salles', ['nom' => 'Gym Avédji', 'gerant_nom' => 'Kofi', 'gerant_telephone' => '93 00 00 01', 'gerant_password' => 'secret12', 'jours_essai' => 14])
            ->assertCreated()->json();
        $this->assertSame('essai', $s['statut_saas']);
        $this->assertCount(3, Formule::withoutGlobalScopes()->where('salle_id', $s['id'])->get());
        $this->getJson('/api/admin/salles')->assertOk()->assertJsonCount(2, 'salles');

        $this->postJson('/api/login', ['telephone' => '93000001', 'password' => 'secret12'])->assertOk()->assertJsonPath('user.role', 'gerant');

        $this->postJson("/api/admin/salles/{$s['id']}/prolonger", ['mois' => 2, 'montant' => 30000, 'moyen' => 'flooz'])->assertOk()->assertJsonPath('statut_saas', 'actif');
        $this->assertSame(30000, (int) $this->getJson('/api/admin/salles')->json('revenu_mois'));

        $this->patchJson("/api/admin/salles/{$this->salle->id}", ['statut_saas' => 'suspendu'])->assertOk();
        Sanctum::actingAs($this->caissier);
        $this->getJson('/api/formules')->assertStatus(402);
        $this->getJson('/api/moi')->assertOk();
    }

    public function test_fin_d_essai_bloque_la_salle(): void
    {
        $this->salle->update(['saas_fin' => today()->subDay()]);
        Sanctum::actingAs($this->caissier);
        $this->getJson('/api/formules')->assertStatus(402);
    }

    // ---------- tâches planifiées et données de départ ----------

    public function test_taches_planifiees(): void
    {
        $this->artisan('salle:relances')->assertSuccessful();
        $this->artisan('salle:resume-soir')->assertSuccessful();
        $this->artisan('salle:verifier-paiements')->assertSuccessful();
        $this->artisan('schedule:list')->assertSuccessful();
    }

    public function test_donnees_de_demonstration(): void
    {
        $this->seed();
        $this->postJson('/api/login', ['telephone' => '90000001', 'password' => 'demo1234'])->assertOk()->assertJsonPath('user.role', 'gerant');
        $this->postJson('/api/login', ['telephone' => '90000000', 'password' => 'demo1234'])->assertOk()->assertJsonPath('user.role', 'super_admin');
    }

    public function test_racine_et_sante(): void
    {
        $this->get('/')->assertOk()->assertJsonStructure(['app', 'api']);
        $this->get('/up')->assertOk();
    }

    public function test_creation_du_super_admin_en_production(): void
    {
        $this->artisan('sportroom:admin', ['telephone' => '90 99 99 99'])
            ->expectsQuestion('Mot de passe (8 caractères minimum)', 'motdepasse')->assertSuccessful();
        $this->postJson('/api/login', ['telephone' => '90999999', 'password' => 'motdepasse'])->assertOk()->assertJsonPath('user.role', 'super_admin');
    }
}
