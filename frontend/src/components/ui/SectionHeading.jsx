export default function SectionHeading({ title, detail, action }) {
  return <div className="hb-section-heading"><div><h2 className="h5 mb-1">{title}</h2>{detail && <p className="hb-muted mb-0">{detail}</p>}</div>{action}</div>;
}
