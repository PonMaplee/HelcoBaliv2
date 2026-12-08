export default function EmptyState({ title, detail, action }) {
  return <div className="hb-empty" role="status"><h2 className="h5">{title}</h2><p className="mb-3">{detail}</p>{action}</div>;
}
