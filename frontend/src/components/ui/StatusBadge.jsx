export default function StatusBadge({ label, tone }) {
  return <span className={`hb-status hb-status-${tone || 'neutral'}`}>{label}</span>;
}
