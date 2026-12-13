// Actualiza los turnos cada 5 segundos con la sesión de la pantalla.
const board = document.querySelector('#turn-board');
const exitUrl = board?.dataset.exitUrl ?? document.currentScript.dataset.exitUrl;

document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !event.repeat && !event.defaultPrevented && exitUrl) {
        window.location.replace(exitUrl);
    }
});

if (board) {
    startBoard(board);
}

function startBoard(board) {
    const list = board.querySelector('[data-board-turns]');
    const empty = board.querySelector('[data-board-empty]');
    const notice = board.querySelector('[data-board-status]');
    const labels = JSON.parse(board.dataset.labels);

    function turnCard(turn) {
        const card = document.createElement('li');
        card.className = 'rounded-2xl border-4 p-6 text-center ' + (turn.status === 'ready' ? 'border-green-500' : 'border-zinc-700');
        const number = document.createElement('p');
        number.className = 'text-7xl font-bold lg:text-8xl';
        number.textContent = turn.number;
        const state = document.createElement('p');
        state.className = 'mt-2 text-2xl lg:text-3xl';
        state.textContent = labels[turn.status] ?? turn.status;
        const label = document.createElement('p');
        label.className = 'text-lg uppercase tracking-widest text-zinc-300';
        label.textContent = 'Turno';
        const reference = document.createElement('p');
        reference.className = 'mt-3 font-mono text-xl font-semibold break-all';
        reference.textContent = turn.reference;
        const time = document.createElement('p');
        time.className = 'text-lg text-zinc-300';
        time.textContent = 'Registrado a las ' + turn.time;
        card.append(label, number, reference, time, state);
        return card;
    }

    async function refresh() {
        try {
            const response = await fetch(board.dataset.url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: AbortSignal.timeout(8000),
            });
            if ([401, 403].includes(response.status)) {
                list.replaceChildren();
                empty.hidden = true;
                notice.textContent = 'Acceso vencido. Iniciá sesión de nuevo.';
                return;
            }
            if (!response.ok) {
                throw new Error(response.status);
            }
            const { data } = await response.json();
            list.replaceChildren(...data.map(turnCard));
            empty.hidden = data.length > 0;
            notice.textContent = 'Turnos de retiro';
        } catch {
            // Se conservan los últimos turnos y se avisa de que pueden estar desactualizados.
            notice.textContent = 'Sin conexión. Reintentando…';
        } finally {
            setTimeout(refresh, 5000);
        }
    }

    refresh();
}
