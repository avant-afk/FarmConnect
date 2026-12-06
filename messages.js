(function () {
    'use strict';

    const conversation = document.querySelector('[data-conversation]');
    if (!conversation) {
        return;
    }

    const list = conversation.querySelector('[data-message-list]');
    const form = conversation.querySelector('[data-message-form]');
    const input = form.elements.message;
    const status = conversation.querySelector('[data-message-status]');
    const orderId = conversation.dataset.orderId;
    let lastId = Number(conversation.dataset.lastId || 0);
    let polling = false;

    function appendMessage(message) {
        const empty = list.querySelector('[data-conversation-empty]');
        if (empty) {
            empty.remove();
        }

        const bubble = document.createElement('article');
        bubble.className = 'message-bubble' + (Number(message.sender_id) === Number(conversation.dataset.userId) ? ' message-own' : '');
        bubble.dataset.messageId = String(message.message_id);

        const meta = document.createElement('div');
        meta.className = 'message-meta';
        const name = document.createElement('strong');
        name.textContent = message.sender_name;
        const time = document.createElement('time');
        time.textContent = message.created_at;
        meta.append(name, time);

        const body = document.createElement('p');
        body.textContent = message.message;
        bubble.append(meta, body);
        list.append(bubble);
        lastId = Math.max(lastId, Number(message.message_id));
        list.scrollTop = list.scrollHeight;
    }

    async function refresh() {
        if (polling || document.hidden) {
            return;
        }
        polling = true;
        try {
            const query = new URLSearchParams({ order: orderId, after: String(lastId) });
            const response = await fetch('message-api.php?' + query.toString(), { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error('Unable to refresh messages');
            }
            const data = await response.json();
            data.messages.forEach(appendMessage);
        } catch (error) {
            status.textContent = 'Could not refresh messages. Check your connection.';
            console.error('FarmConnect message refresh failed:', error);
        } finally {
            polling = false;
        }
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        const message = input.value.trim();
        if (!message || message.length > 2000) {
            status.textContent = 'Enter a message between 1 and 2,000 characters.';
            return;
        }

        const submit = form.querySelector('button[type="submit"]');
        submit.disabled = true;
        status.textContent = 'Sending…';
        try {
            const formData = new FormData();
            formData.append('csrf_token', conversation.dataset.csrf);
            formData.append('order_id', orderId);
            formData.append('message', message);
            const response = await fetch('message-api.php', {
                method: 'POST',
                body: formData,
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (!response.ok) {
                throw new Error(data.error || 'The message could not be sent.');
            }
            appendMessage(data.message);
            input.value = '';
            status.textContent = 'Messages are visible only to this buyer and farmer.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            submit.disabled = false;
            input.focus();
        }
    });

    list.scrollTop = list.scrollHeight;
    window.setInterval(refresh, 5000);
})();
