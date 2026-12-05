import axios from 'axios';
import { reactive, readonly } from 'vue';

const state = reactive({ total: 0, by_case: {}, notifications: [] });
export const mailSummary = readonly(state);
let generation = 0;
let owner = null;

export function setMailSummaryOwner(userId) {
    owner = userId;
    ++generation;
    Object.assign(state, { total: 0, by_case: {}, notifications: [] });
}

export async function refreshMailSummary() {
    if (!owner) return;
    const request = ++generation;
    try {
        const { data } = await axios.get('/api/mail/summary');
        if (request === generation) Object.assign(state, data);
    } catch (error) {
        if (request === generation && [401, 403].includes(error.response?.status)) setMailSummaryOwner(null);
    }
}

export function mailUnreadFor(id) {
    return Number(state.by_case[id] || 0);
}