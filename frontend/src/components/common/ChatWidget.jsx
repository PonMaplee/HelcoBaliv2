import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../../services/dashboardApi';

const MAX_EDGE = 1200;      // px, sisi terpanjang
const MAX_DATA_URL = 1500000; // ~1,1 MB gambar, cukup untuk Mongo + kuota cerita

function timeLabel(iso) {
  if (!iso) return '';
  try {
    return new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit' }).format(new Date(iso));
  } catch {
    return '';
  }
}

// Kompres di browser: hemat kuota dan aman untuk Render free (tanpa disk).
function fileToDataUrl(file) {
  return new Promise((resolve, reject) => {
    if (!file.type.startsWith('image/')) { reject(new Error('File bukan gambar.')); return; }
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      const scale = Math.min(1, MAX_EDGE / Math.max(img.width, img.height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(img.width * scale);
      canvas.height = Math.round(img.height * scale);
      canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
      URL.revokeObjectURL(url);
      resolve(canvas.toDataURL('image/jpeg', 0.75));
    };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Gambar tidak bisa dibaca.')); };
    img.src = url;
  });
}

export default function ChatWidget({ user }) {
  const [open, setOpen] = useState(false);
  const [threads, setThreads] = useState([]);
  const [unread, setUnread] = useState(0);
  const [activeStoreId, setActiveStoreId] = useState(null);
  const [messages, setMessages] = useState([]);
  const [draft, setDraft] = useState('');
  const [image, setImage] = useState('');
  const [sending, setSending] = useState(false);
  const [error, setError] = useState('');
  const bodyRef = useRef(null);
  const fileRef = useRef(null);

  const isAdmin = user?.role === 'admin';

  const loadThreads = useCallback(async () => {
    try {
      const data = await api.chats();
      setThreads(data.threads || []);
      setUnread(data.unread || 0);
    } catch { /* abaikan */ }
  }, []);

  const loadMessages = useCallback(async (storeId) => {
    try {
      const data = await api.chatMessages(storeId);
      setMessages(data.messages || []);
      const meta = await api.chats();
      setThreads(meta.threads || []);
      setUnread(meta.unread || 0);
    } catch { /* abaikan */ }
  }, []);

  useEffect(() => {
    loadThreads();
    const id = window.setInterval(loadThreads, 4000);
    return () => window.clearInterval(id);
  }, [loadThreads]);

  useEffect(() => {
    setActiveStoreId((prev) => {
      if (isAdmin) {
        if (prev && threads.some((thread) => thread.storeId === prev)) return prev;
        return threads[0]?.storeId ?? null;
      }
      return prev ?? threads[0]?.storeId ?? null;
    });
  }, [threads, isAdmin]);

  useEffect(() => {
    if (!open || !activeStoreId) { setMessages([]); return undefined; }
    loadMessages(activeStoreId);
    const id = window.setInterval(() => loadMessages(activeStoreId), 4000);
    return () => window.clearInterval(id);
  }, [open, activeStoreId, loadMessages]);

  useEffect(() => {
    const el = bodyRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, [messages, open]);

  async function pickImage(event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    setError('');
    try {
      const dataUrl = await fileToDataUrl(file);
      if (dataUrl.length > MAX_DATA_URL) throw new Error('Gambar terlalu besar, coba yang lebih kecil.');
      setImage(dataUrl);
    } catch (err) {
      setError(err.message || 'Gagal membaca gambar.');
    }
  }

  async function send(event) {
    event.preventDefault();
    const body = draft.trim();
    if ((!body && !image) || !activeStoreId || sending) return;
    setSending(true);
    setError('');
    try {
      await api.sendChat(activeStoreId, image ? { body, image } : { body });
      setDraft('');
      setImage('');
      await loadMessages(activeStoreId);
    } catch (err) {
      setError(err.message || 'Gagal mengirim pesan.');
    } finally {
      setSending(false);
    }
  }

  return (
    <>
      {!open ? (
        <button className="hb-chat-fab" type="button" aria-label="Buka chat" onClick={() => setOpen(true)}>
          <i className="bi bi-chat-dots" aria-hidden="true" />
          {unread > 0 && <span className="hb-chat-badge" aria-label={`${unread} pesan belum dibaca`}>{unread > 99 ? '99+' : unread}</span>}
        </button>
      ) : (
        <div className="hb-chat-panel" role="dialog" aria-modal="true" aria-label="Chat">
          <div className="hb-chat-header">
            <div className="hb-chat-title">
              {isAdmin && threads.length ? (
                <select className="hb-chat-store" value={activeStoreId ?? ''} onChange={(event) => setActiveStoreId(event.target.value)} aria-label="Pilih gerai">
                  {threads.map((thread) => <option key={thread.storeId} value={thread.storeId}>{thread.storeName}</option>)}
                </select>
              ) : <span>{threads[0]?.storeName || 'Chat HelcoBali'}</span>}
            </div>
            <button className="hb-icon-button" type="button" aria-label="Tutup chat" onClick={() => setOpen(false)}><i className="bi bi-x-lg" aria-hidden="true" /></button>
          </div>
          <div className="hb-chat-body" ref={bodyRef}>
            {!activeStoreId ? <p className="hb-muted hb-chat-empty">Belum ada gerai untuk diajak chat.</p>
              : messages.length === 0 ? <p className="hb-muted hb-chat-empty">Belum ada pesan. Mulai percakapan.</p>
                : messages.map((message) => {
                  const mine = message.fromRole === user?.role;
                  return (
                    <div key={message.id} className={`hb-chat-msg ${mine ? 'hb-chat-mine' : 'hb-chat-theirs'}`}>
                      {message.image && <a href={message.image} target="_blank" rel="noreferrer"><img className="hb-chat-img" src={message.image} alt="Lampiran" loading="lazy" /></a>}
                      {message.body && <div className="hb-chat-bubble">{message.body}</div>}
                      <span className="hb-chat-time">{timeLabel(message.createdAt)}</span>
                    </div>
                  );
                })}
          </div>
          <form className="hb-chat-input" onSubmit={send}>
            {image && <div className="hb-chat-attach"><img src={image} alt="Pratinjau" /><button type="button" className="hb-chat-attach-x" aria-label="Hapus gambar" onClick={() => setImage('')}>×</button></div>}
            {error && <span className="hb-chat-error">{error}</span>}
            <label className="hb-chat-file" title="Lampirkan gambar">
              <i className="bi bi-image" aria-hidden="true" />
              <input ref={fileRef} type="file" accept="image/*" hidden onChange={pickImage} />
            </label>
            <input className="form-control" type="text" maxLength={1000} placeholder="Tulis pesan…" value={draft} onChange={(event) => setDraft(event.target.value)} aria-label="Tulis pesan" />
            <button className="btn hb-btn-gold" type="submit" disabled={(!draft.trim() && !image) || sending}>Kirim</button>
          </form>
        </div>
      )}
    </>
  );
}
