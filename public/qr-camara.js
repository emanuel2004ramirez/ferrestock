// Lee el QR del ticket con la cámara usando BarcodeDetector, sin librerías.
// El navegador solo da la cámara en https o en localhost.
const panel = document.querySelector('[data-qr-scanner]');
const start = panel.querySelector('[data-qr-start]');
const stop = panel.querySelector('[data-qr-stop]');
const video = panel.querySelector('video');
const message = panel.querySelector('[data-qr-message]');
const input = document.querySelector('input[name="ticket_code"]');

let stream = null;

function close() {
    stream?.getTracks().forEach(track => track.stop());
    stream = null;
    video.hidden = stop.hidden = true;
    start.hidden = false;
}

async function scan(detector) {
    while (stream) {
        const found = await detector.detect(video).catch(() => []);
        const code = found
            .map(barcode => barcode.rawValue.replace(/[\s-]/g, '').toUpperCase())
            .find(value => /^[A-Z0-9]{16}$/.test(value));
        if (code && stream) {
            close();
            input.value = code;
            input.form.requestSubmit();
            return;
        }
        await new Promise(resolve => setTimeout(resolve, 200));
    }
}

async function open() {
    start.hidden = true;
    message.textContent = '';
    try {
        const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        video.srcObject = stream;
        video.hidden = stop.hidden = false;
        await video.play();
        await scan(detector);
    } catch {
        close();
        message.textContent = 'No se pudo usar la cámara. Revisa el permiso o escribe el código.';
    }
}

if ('BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
    start.hidden = false;
    start.addEventListener('click', open);
    stop.addEventListener('click', close);
    window.addEventListener('pagehide', close);
} else {
    message.textContent = 'Este navegador no puede leer el QR con la cámara. Usa Chrome en Android (con https) o escribe el código.';
}
