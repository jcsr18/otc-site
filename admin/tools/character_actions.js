(function () {
    'use strict';
    const form = document.getElementById('character-action-form');
    if (!form) return;
    const actionSelect = document.getElementById('character-action-kind');
    const itemFields = document.getElementById('character-item-fields');
    const teleportFields = document.getElementById('character-teleport-fields');
    const townSelect = document.getElementById('character-town-id');
    const coords = ['character-x', 'character-y', 'character-z'].map((id) => document.getElementById(id));
    const statusBox = document.getElementById('character-action-status');
    const submitButton = document.getElementById('character-action-submit');

    function syncFields() {
        const item = actionSelect.value === 'grant_item';
        const teleport = actionSelect.value === 'teleport';
        itemFields.hidden = !item;
        teleportFields.hidden = !teleport;
        itemFields.querySelectorAll('input, select').forEach((field) => { field.disabled = !item; });
        [townSelect, ...coords].forEach((field) => { field.disabled = !teleport; });
        coords.forEach((field) => { field.required = teleport && !townSelect.value; });
    }
    function uuidV4() {
        if (!window.crypto || !window.crypto.getRandomValues) throw new Error('secure random unavailable');
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
        return hex.slice(0,8)+'-'+hex.slice(8,12)+'-'+hex.slice(12,16)+'-'+hex.slice(16,20)+'-'+hex.slice(20);
    }
    const messages = {
        delivered_inventory: 'Item entregue no inventário.',
        delivered_inbox: 'Item entregue no Inbox.',
        teleported: 'Personagem teleportado.',
        kicked: 'Personagem desconectado.',
        expired: 'Solicitação expirou antes de ser processada.',
        unauthorized: 'Canary recusou: ator sem permissão para esta ação.',
        target_not_found: 'Personagem não encontrado no Canary.',
        target_offline: 'A ação exige que o personagem esteja online.',
        invalid_item: 'Canary recusou o ID do item.',
        invalid_quantity: 'Canary recusou a quantidade.',
        invalid_payload: 'Canary recusou os dados enviados.',
        target_busy: 'Personagem ocupado; ação recusada.',
        destination_invalid: 'Destino não reconhecido pelo Canary.',
        delivery_refused: 'Canary recusou a entrega.',
        teleport_refused: 'Canary recusou o teleporte.',
        kick_refused: 'Canary recusou a desconexão.',
        save_failed: 'Falha ao salvar; verifique o personagem antes de tentar novamente.',
        execution_uncertain: 'Execução incerta; reconcilie o estado no jogo antes de reenviar.'
    };
    function show(message, kind) {
        statusBox.className = 'mt-3 alert alert-' + kind;
        statusBox.textContent = message;
    }
    const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));
    async function statusFor(requestId) {
        const response = await fetch(form.dataset.endpoint + '?request_id=' + encodeURIComponent(requestId), {
            credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'status_unavailable');
        return data.request;
    }
    async function poll(requestId) {
        const deadline = Date.now() + 120000;
        while (Date.now() < deadline) {
            await wait(1000);
            try {
                const request = await statusFor(requestId);
                if (request.status === 'pending' || request.status === 'processing') {
                    show('Solicitação ' + request.status + '… ID: ' + requestId, 'info');
                    continue;
                }
                if (request.status === 'succeeded') {
                    show((messages[request.result_code] || 'Ação concluída: ' + request.result_code) + ' ID: ' + requestId, 'success');
                    return;
                }
                if (request.status === 'indeterminate') {
                    show((messages[request.result_code] || 'Execução incerta.') + ' Reconcilie no jogo antes de novo envio. ID: ' + requestId, 'warning');
                    return;
                }
                if (request.status === 'rejected') {
                    show((messages[request.result_code] || 'Ação recusada: ' + request.result_code) + ' ID: ' + requestId, 'danger');
                    return;
                }
                show('Estado inesperado do Canary. ID: ' + requestId, 'warning');
                return;
            } catch (error) {
                show('Aguardando estado da solicitação… ID: ' + requestId, 'info');
            }
        }
        show('Sem estado terminal após 2 minutos. Confira no Canary antes de reenviar. ID: ' + requestId, 'warning');
    }

    actionSelect.addEventListener('change', syncFields);
    townSelect.addEventListener('change', syncFields);
    syncFields();
    submitButton.disabled = form.dataset.enabled !== '1';

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const action = actionSelect.value;
        if (action === 'teleport' && !window.confirm('Confirmar teleporte para o destino escolhido?')) return;
        if (action === 'kick' && !window.confirm('Confirmar desconexão imediata do personagem?')) return;

        let requestId;
        try { requestId = uuidV4(); } catch (error) {
            show('Não foi possível criar um identificador seguro; nenhuma ação foi enviada.', 'danger');
            return;
        }
        const payload = new FormData(form);
        payload.set('request_id', requestId);
        payload.set('confirmed', (action === 'teleport' || action === 'kick') ? '1' : '0');
        submitButton.disabled = true;
        show('Enviando solicitação… ID: ' + requestId, 'info');
        try {
            let response;
            let data;
            try {
                response = await fetch(form.dataset.endpoint, {
                    method: 'POST', body: payload, credentials: 'same-origin', cache: 'no-store',
                    headers: { 'Accept': 'application/json' }
                });
                data = await response.json();
            } catch (networkError) {
                // The same UUID makes a retry idempotent if the first response was lost.
                response = await fetch(form.dataset.endpoint, {
                    method: 'POST', body: payload, credentials: 'same-origin', cache: 'no-store',
                    headers: { 'Accept': 'application/json' }
                });
                data = await response.json();
            }
            if (!response.ok) {
                show('A solicitação não foi enfileirada: ' + (data.error || 'erro desconhecido') + '.', 'danger');
                return;
            }
            show('Solicitação aceita pela fila. Aguardando o Canary… ID: ' + requestId, 'info');
            await poll(requestId);
        } catch (error) {
            show('Não foi possível confirmar o envio. Confira o estado pelo ID antes de reenviar: ' + requestId, 'warning');
        } finally {
            submitButton.disabled = false;
        }
    });
})();
