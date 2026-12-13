function multiply(a, b) {
    let product = 0;
    while (b) {
        if (b & 1) {
            product ^= a;
        }
        b >>= 1;
        a = (a << 1) ^ (a & 128 ? 0x11d : 0);
    }
    return product;
}

// QR version 1-Q has one block with 13 data and 13 Reed-Solomon codewords.
function codewords(code) {
    const alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    let bits = '0010' + '000010000';
    for (let i = 0; i < code.length; i += 2) {
        const pair = alphabet.indexOf(code[i]) * 45 + alphabet.indexOf(code[i + 1]);
        bits += pair.toString(2).padStart(11, '0');
    }
    const data = (bits + '000').match(/.{8}/g).map(byte => parseInt(byte, 2));
    const generator = [1];
    let root = 1;
    for (let i = 0; i < 13; i++) {
        generator.push(0);
        for (let j = generator.length - 1; j > 0; j--) {
            generator[j] ^= multiply(generator[j - 1], root);
        }
        root = multiply(root, 2);
    }
    const remainder = [...data, ...Array(13).fill(0)];
    for (let i = 0; i < data.length; i++) {
        const factor = remainder[i];
        generator.forEach((value, j) => {
            remainder[i + j] ^= multiply(value, factor);
        });
    }
    return [...data, ...remainder.slice(13)];
}

export function ticketMatrix(code) {
    if (!/^[A-Z0-9]{16}$/.test(code)) {
        throw new Error('Formato de ticket inválido');
    }
    const grid = Array.from({ length: 21 }, () => Array(21).fill(null));
    for (const [cx, cy] of [[3, 3], [17, 3], [3, 17]]) {
        for (let y = Math.max(0, cy - 4); y <= Math.min(20, cy + 4); y++) {
            for (let x = Math.max(0, cx - 4); x <= Math.min(20, cx + 4); x++) {
                const distance = Math.max(Math.abs(x - cx), Math.abs(y - cy));
                grid[y][x] = distance === 3 || distance <= 1;
            }
        }
    }
    for (let i = 8; i <= 12; i++) {
        grid[6][i] = grid[i][6] = i % 2 === 0;
    }
    // Both copies of the format information for level Q, mask 0.
    const format = 0x355f;
    const positions = [0, 1, 2, 3, 4, 5, 7, 8];
    for (let i = 0; i < 15; i++) {
        const dark = Boolean(format & (1 << i));
        if (i < 8) {
            grid[positions[i]][8] = grid[8][20 - i] = dark;
        } else {
            grid[8][positions[14 - i]] = grid[i + 6][8] = dark;
        }
    }
    grid[13][8] = true;
    const bytes = codewords(code);
    let bit = 0;
    let upward = true;
    for (let right = 20; right > 0; right -= 2) {
        if (right === 6) {
            right--;
        }
        for (let step = 0; step < 21; step++) {
            const y = upward ? 20 - step : step;
            for (const x of [right, right - 1]) {
                if (grid[y][x] !== null) {
                    continue;
                }
                const dark = Boolean(bytes[bit >> 3] & (128 >> (bit % 8)));
                grid[y][x] = dark !== ((x + y) % 2 === 0);
                bit++;
            }
        }
        upward = !upward;
    }
    return grid;
}

if (typeof document !== 'undefined') {
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.repeat || event.defaultPrevented) {
            return;
        }
        if (window.history.length === 1 || window.opener) {
            window.close();
        } else {
            window.history.back();
        }
    });

    const svg = document.querySelector('[data-pickup-matrix]');
    if (svg) {
        const code = document.querySelector('[data-ticket-code]').textContent.replaceAll('-', '').trim();
        const path = ticketMatrix(code).map((row, y) =>
            row.map((dark, x) => dark ? 'M' + x + ' ' + y + 'h1v1h-1z' : '').join('')
        ).join('');
        svg.querySelector('path').setAttribute('d', path);
        svg.removeAttribute('hidden');
    }
}
