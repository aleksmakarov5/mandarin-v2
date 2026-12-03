import axios from 'axios';
export const base = id => `/api/applications/${id}/defectation`;
export const key = () => crypto.randomUUID();
export const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
export const message = e => Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || e.message || 'Ошибка запроса';
// Фото загружаются через настроенный axios, поэтому поддерживаются bearer и cookie auth.
export async function photoBlob(url, signal) {
    const u = new URL(url, window.location.origin); if (u.origin !== window.location.origin) throw Error('Недопустимый адрес фото');
    const r = await axios.get(u.pathname + u.search, { responseType: 'blob', signal }); return URL.createObjectURL(r.data);
}
export function notifyPhotosChanged(applicationId, documentId) { window.dispatchEvent(new CustomEvent('mandarin:gallery-changed', { detail: { applicationId: Number(applicationId), documentId: Number(documentId) } })); }
