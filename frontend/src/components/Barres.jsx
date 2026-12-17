/** Barres horizontales simples, en HTML ; la plus haute en bleu plein */
export default function Barres({ donnees, format = (v) => v }) {
  const max = Math.max(1, ...donnees.map((d) => d.valeur));
  return (
    <div style={{ display: 'grid', gap: 7 }}>
      {donnees.map((d) => (
        <div key={d.label} style={{ display: 'grid', gridTemplateColumns: '56px minmax(0,1fr) 74px', gap: 10, alignItems: 'center', fontSize: 14 }}>
          <span className="hint" style={{ margin: 0 }}>{d.label}</span>
          <div style={{ background: 'var(--fill)', borderRadius: 5, height: 16, overflow: 'hidden' }}>
            <div style={{ width: `${(d.valeur / max) * 100}%`, height: '100%', borderRadius: 5, background: d.valeur === max ? 'var(--blue)' : 'color-mix(in srgb, var(--blue) 45%, var(--surface))' }} />
          </div>
          <b style={{ textAlign: 'right', fontWeight: 600 }}>{format(d.valeur)}</b>
        </div>
      ))}
    </div>
  );
}
