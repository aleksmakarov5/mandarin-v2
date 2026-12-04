import axios from 'axios';

const root = '/api/case-chat';

function options(signal) {
    return {
        signal,
        timeout: 30000,
        headers: {
            Accept: 'application/json',
        },
    };
}

function caseUrl(id) {
    return `${root}/applications/${Number(id)}`;
}

export async function getChatContext(id, signal) {
    const response = await axios.get(
        `${caseUrl(id)}/context`,
        options(signal)
    );

    return response.data;
}

export async function getChatMessages(id, params = {}, signal) {
    const response = await axios.get(
        `${caseUrl(id)}/messages`, {
            ...options(signal),
            params,
        }
    );

    return response.data;
}

export async function getChatMessage(id, messageId, signal) {
    const response = await axios.get(
        `${caseUrl(id)}/messages/${Number(messageId)}`,
        options(signal)
    );

    return response.data;
}

export async function sendChatMessage(id, payload, signal) {
    const form = new FormData();

    form.append('client_token', payload.client_token);
    form.append('body', payload.body || '');
    form.append('audience', payload.audience);

    if (payload.reply_to_id) {
        form.append(
            'reply_to_id',
            String(payload.reply_to_id)
        );
    }

    for (const recipientId of payload.recipient_ids || []) {
        form.append(
            'recipient_ids[]',
            String(recipientId)
        );
    }

    for (const file of payload.images || []) {
        form.append('images[]', file, file.name);
    }

    const response = await axios.post(
        `${caseUrl(id)}/messages`,
        form,
        options(signal)
    );

    return response.data;
}

export async function readChatMessages(id, messageIds, signal) {
    const response = await axios.post(
        `${caseUrl(id)}/read`, { message_ids: messageIds },
        options(signal)
    );

    return response.data;
}

export async function markChatMessageUnread(id, messageId, signal) {
    const response = await axios.post(
        `${caseUrl(id)}/messages/${Number(messageId)}/unread`, {},
        options(signal)
    );

    return response.data;
}

export async function getChatSummary(signal) {
    const response = await axios.get(
        `${root}/summary`,
        options(signal)
    );

    return response.data;
}

export async function getChatNotifications(signal) {
    const response = await axios.get(
        `${root}/notifications`,
        options(signal)
    );

    return response.data;
}