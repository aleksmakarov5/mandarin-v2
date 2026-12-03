import axios from 'axios';

export async function getChatContext(
    applicationId,
    signal
) {
    const response = await axios.get(
        `/api/case-chat/applications/${applicationId}/context`, {
            signal,
            headers: {
                Accept: 'application/json',
            },
        }
    );

    return response.data;
}


export async function getChatMessages(
    applicationId,
    params = {},
    signal
) {
    const response = await axios.get(
        `/api/case-chat/applications/${applicationId}/messages`, {
            params,
            signal,
            headers: {
                Accept: 'application/json',
            },
        }
    );

    return response.data;
}


export async function sendChatMessage(
    applicationId,
    payload,
    signal
) {
    const response = await axios.post(
        `/api/case-chat/applications/${applicationId}/messages`,
        payload, {
            signal,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
        }
    );

    return response.data;
}

export async function readChatMessages(
    applicationId,
    messageIds,
    signal
) {
    const response = await axios.post(
        `/api/case-chat/applications/${applicationId}/read`, {
            message_ids: messageIds,
        }, {
            signal,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
        }
    );

    return response.data;
}

export async function markChatMessageUnread(
    applicationId,
    messageId,
    signal
) {
    const response = await axios.post(
        `/api/case-chat/applications/${applicationId}` +
        `/messages/${messageId}/unread`, {}, {
            signal,
            headers: {
                Accept: 'application/json',
            },
        }
    );

    return response.data;
}

export async function getChatSummary(signal) {
    const response = await axios.get(
        '/api/case-chat/summary', {
            signal,
            headers: {
                Accept: 'application/json',
            },
        }
    );

    return response.data;
}