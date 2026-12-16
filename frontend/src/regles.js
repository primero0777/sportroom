// Même logique que backend/app/Services/TicketChecker.php, pour le scan hors ligne.
const JOUR = 86400000;
const hm = (d) => new Date(d).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
const dm = (d) => new Date(d).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' });
const f = (n) => new Intl.NumberFormat('fr-FR').format(n) + ' F';

export function verifier(t, maintenant = Date.now(), delaiMinutes = 60) {
  const type = t.formule.type;
  const fin = new Date(t.fin).getTime();
  const entrees = (t.entrees || []).map((d) => new Date(d).getTime()).sort((a, b) => a - b);
  const derniere = entrees.at(-1);
  const solde = t.solde || 0;
  const r = (statut, message) => ({ statut, message });

  if (t.debut && maintenant < new Date(t.debut).getTime()) return r('bad', 'Valable à partir du ' + dm(t.debut));
  if (maintenant > fin) return r('bad', 'Expiré le ' + dm(fin));
  if ((type === 'seance' || type === 'cours') && derniere) return r('bad', 'Ticket déjà utilisé à ' + hm(derniere));
  if (type === 'carnet' && (t.seances_restantes ?? 0) <= 0) return r('bad', 'Plus aucune séance sur le carnet');
  if (t.formule.une_entree_par_jour && derniere && new Date(derniere).toDateString() === new Date(maintenant).toDateString())
    return r('bad', "Déjà entré aujourd'hui à " + hm(derniere));
  if (solde > 0 && t.solde_limite && maintenant > new Date(t.solde_limite).getTime())
    return r('bad', 'Solde impayé : ' + f(solde) + ' à régler en caisse');
  if (type !== 'carnet' && derniere && maintenant - derniere < delaiMinutes * 60000)
    return r('alert', 'Déjà entré à ' + hm(derniere) + ' : vérifiez la photo');
  if (solde > 0) return r('warn', 'Reste ' + f(solde) + ' à payer' + (t.solde_limite ? ' avant le ' + dm(t.solde_limite) : ''));
  if (['semaine', 'mois', 'carnet'].includes(type) && fin - maintenant < 2 * JOUR)
    return r('warn', 'Expire le ' + dm(fin) + ' : pensez à renouveler');
  if (type === 'carnet' && t.seances_restantes <= 2) return r('warn', `Plus que ${t.seances_restantes - 1} séance(s) après celle-ci`);
  return r('ok', "Valide jusqu'au " + dm(fin));
}
