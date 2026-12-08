import { useEffect, useMemo, useRef } from 'react';
import Chart from 'chart.js/auto';
import EmptyState from '../ui/EmptyState';
import { sum, todayISO } from '../../utils/dashboardModel';

export default function TrendChart({ activities, range, setRange, emptyTitle, emptyDetail }) {
  const canvasRef = useRef(null);
  const sales = activities.filter((item) => item.kind === 'terjual' || item.kind === 'retur');
  const series = useMemo(() => {
    const shortDate = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' });
    const result = [];
    const now = new Date();
    for (let offset = range - 1; offset >= 0; offset -= 1) {
      const day = new Date(now);
      day.setDate(day.getDate() - offset);
      const date = todayISO(day);
      const entries = activities.filter((item) => item.date === date);
      result.push({ date, label: shortDate.format(day), sold: sum(entries.filter((item) => item.kind === 'terjual'), 'quantity'), returned: sum(entries.filter((item) => item.kind === 'retur'), 'quantity') });
    }
    return result;
  }, [activities, range]);

  useEffect(() => {
    if (!canvasRef.current || !sales.length) return undefined;
    const chart = new Chart(canvasRef.current, {
      type: 'line',
      data: {
        labels: series.map((item) => item.label),
        datasets: [
          { label: 'Terjual', data: series.map((item) => item.sold), borderColor: '#806000', backgroundColor: '#d4af37', tension: 0, borderWidth: 2 },
          { label: 'Retur', data: series.map((item) => item.returned), borderColor: '#394047', backgroundColor: '#394047', tension: 0, borderWidth: 2 },
        ],
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });
    return () => chart.destroy();
  }, [sales.length, series]);

  return <section className="hb-panel hb-chart-panel" aria-labelledby="hb-chart-heading">
    <div className="hb-section-heading"><h2 id="hb-chart-heading" className="h5 mb-0">Penjualan & retur</h2><label className="visually-hidden" htmlFor="hb-range">Rentang grafik</label><select id="hb-range" className="form-select" value={range} onChange={(event) => setRange(Number(event.target.value))}><option value={7}>7 hari</option><option value={30}>30 hari</option><option value={90}>90 hari</option></select></div>
    {sales.length ? <><div className="hb-chart"><canvas ref={canvasRef} role="img" aria-label={`Grafik laporan penjualan dan retur, ${range} hari terakhir`} /></div><table className="visually-hidden"><caption>Data grafik penjualan dan retur</caption><thead><tr><th>Tanggal</th><th>Terjual</th><th>Retur</th></tr></thead><tbody>{series.map((item) => <tr key={item.date}><td>{item.date}</td><td>{item.sold}</td><td>{item.returned}</td></tr>)}</tbody></table></>
      : <EmptyState title={emptyTitle} detail={emptyDetail} />}
  </section>;
}
