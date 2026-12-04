import {
    onBeforeUnmount,
    onMounted,
} from 'vue';

export function useChatVisibility({
    opened,
    history,
    messages,
    readMessages,
}) {
    const visibleSince = new Map();

    let timer = null;
    let busy = false;
    let retryAfter = 0;

    async function inspect() {
        const root = history.value;

        if (!opened.value ||
            !root ||
            document.hidden ||
            !document.hasFocus() ||
            !root.getClientRects().length
        ) {
            visibleSince.clear();
            return;
        }

        if (busy || Date.now() < retryAfter) return;

        const bounds = root.getBoundingClientRect();
        const now = Date.now();

        const candidates = new Set(
            messages.value
            .filter(item => (
                item.is_unread === true &&
                item.can_mark_unread === true
            ))
            .map(item => Number(item.id))
        );

        const ready = [];
        const visibleNow = new Set();

        for (const element of root.querySelectorAll(
                '[data-chat-message-id]'
            )) {
            const id = Number(element.dataset.chatMessageId);

            if (!candidates.has(id)) continue;

            const bubble = element.querySelector('.cc-bubble') || element;
            const box = bubble.getBoundingClientRect();

            const height = Math.max(
                0,
                Math.min(box.bottom, bounds.bottom) -
                Math.max(box.top, bounds.top)
            );

            const width = Math.max(
                0,
                Math.min(box.right, bounds.right) -
                Math.max(box.left, bounds.left)
            );

            /*
             * Длинное сообщение может быть выше ленты.
             * Для него сравниваем с высотой видимой области,
             * а не требуем показать всё сообщение целиком.
             */
            const enough = height >= Math.min(
                    box.height * 0.6,
                    bounds.height * 0.6
                ) &&
                width >= Math.min(
                    box.width * 0.6,
                    bounds.width * 0.6
                ) &&
                height > 0 &&
                width > 0;

            if (!enough) continue;

            visibleNow.add(id);

            if (!visibleSince.has(id)) {
                visibleSince.set(id, now);
            }

            if (now - visibleSince.get(id) >= 900) {
                ready.push(id);
            }
        }

        for (const id of visibleSince.keys()) {
            if (!visibleNow.has(id)) visibleSince.delete(id);
        }

        if (!ready.length) return;

        busy = true;

        try {
            await readMessages(ready.slice(0, 100));
        } finally {
            /*
             * Не повторяем запросы слишком часто
             * при ошибке сети или ручном unread.
             */
            retryAfter = Date.now() + 1800;
            ready.forEach(id => visibleSince.delete(id));
            busy = false;
        }
    }

    function reset() {
        visibleSince.clear();
    }

    onMounted(() => {
        timer = window.setInterval(inspect, 300);

        window.addEventListener('blur', reset);
        document.addEventListener('visibilitychange', reset);
    });

    onBeforeUnmount(() => {
        window.clearInterval(timer);

        window.removeEventListener('blur', reset);
        document.removeEventListener('visibilitychange', reset);
    });
}