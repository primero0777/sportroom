/** Barres horizontales simples, en HTML */
export default function Barres({ donnees, format = (v) => v, accent }) {
  const max = Math.max(1, ...donnees.map((d) => d.valeur));
  return (
    <div style={{ display: 'grid', gap: 6 }}>
      {donnees.map((d) => (
        <div key={d.label} style={{ display: 'grid', gridTemplateColumns: '64px minmax(0,1fr) 72px', gap: 8, alignItems: 'center', fontSize: 14 }}>
          <span className="hint" style={{ margin: 0 }}>{d.label}</span>
          <div style={{ background: 'var(--plane)', borderRadius: 4, height: 18 }}>
            <div style={{ width: `${(d.valeur / max) * 100}%`, height: '100%', borderRadius: 4, background: d.valeur === max && accent ? 'var(--acc)' : 'var(--ink)' }} />
          </div>
          <b style={{ textAlign: 'right' }}>{format(d.valeur)}</b>
        </div>
      ))}
    </div>
  );
}
