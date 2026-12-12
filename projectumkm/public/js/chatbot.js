const page = document.querySelector('.chat-page');
const conversation = document.querySelector('#conversation');
const chatForm = document.querySelector('#chat-form');
const analysisForm = document.querySelector('#analysis-form');
const chatInput = document.querySelector('#chat-input');
const sendButton = document.querySelector('#send-button');
const consent = document.querySelector('#ai-consent');
const status = document.querySelector('#chat-status');
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const hasBusinessLocation = page.dataset.hasBusinessLocation === 'true';
const limitedDataCheck = document.querySelector('#continue-limited-data');
const analysisTypeSelect = document.querySelector('#analysis-type');
const analysisProductSelect = document.querySelector('#analysis-product');

const simulationQuestions = [
    { key: 'product', label: 'Nama barang', prompt: 'Barang apa yang ingin Anda simulasikan? Contoh: Minyak goreng 1 liter.', type: 'text', maxLength: 80 },
    { key: 'unit', label: 'Satuan barang', prompt: 'Satuan barangnya apa? Contoh: pcs, botol, kg, atau liter.', type: 'text', maxLength: 20, suggestions: ['pcs', 'botol', 'kg'] },
    { key: 'current_stock', label: 'Stok tersedia', prompt: 'Berapa stok barang yang tersedia sekarang? Masukkan angka saja.', type: 'number', min: 0, max: 100000000 },
    { key: 'average_daily_sales', label: 'Penjualan harian', prompt: 'Rata-rata berapa unit terjual per hari? Boleh menggunakan perkiraan.', type: 'number', min: 0.01, max: 1000000 },
    { key: 'lead_time_days', label: 'Lama pengiriman', prompt: 'Biasanya berapa hari pesanan sampai dari pemasok? Masukkan jumlah hari.', type: 'integer', min: 1, max: 365 },
    { key: 'safety_stock', label: 'Stok pengaman', prompt: 'Berapa stok pengaman yang ingin disiapkan? Jika belum tahu, Anda bisa pilih 0.', type: 'number', min: 0, max: 100000000, suggestions: ['0'] },
    { key: 'in_transit', label: 'Stok dalam pengiriman', prompt: 'Berapa stok yang sedang dikirim pemasok? Pilih 0 jika tidak ada.', type: 'number', min: 0, max: 100000000, suggestions: ['0'] },
    { key: 'order_interval_days', label: 'Jarak antar pesanan', prompt: 'Setiap berapa hari Anda biasanya memesan stok? Contoh: 7 hari.', type: 'integer', min: 1, max: 365, suggestions: ['7', '14'] },
    { key: 'pack_size', label: 'Isi kemasan pemasok', prompt: 'Berapa unit isi satu kemasan dari pemasok? Jika bisa pesan satuan, pilih 1.', type: 'integer', min: 1, max: 1000000, suggestions: ['1', '6', '12'] },
    { key: 'unit_purchase_price', label: 'Harga beli per satuan', prompt: 'Berapa harga beli per satuan barang dalam rupiah? Masukkan angka saja, contoh 15000.', type: 'number', min: 0.01, max: 100000000000 },
];

let mode = 'chat';
let simulationAnswers = {};
let questionIndex = 0;
let simulationAnalysisRun = 0;
let evaluationAnalysisRun = 0;

function setStep(activeStep) {
    document.querySelectorAll('.flow-step').forEach((step) => {
        const isCurrent = Number(step.dataset.step) === activeStep;
        step.classList.toggle('is-current', isCurrent);

        if (isCurrent) {
            step.setAttribute('aria-current', 'step');
        } else {
            step.removeAttribute('aria-current');
        }
    });
}

function scrollToBottom() {
    const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    conversation.scrollTo({ top: conversation.scrollHeight, behavior });
}

function formatNumber(value) {
    return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(value);
}

function formatCurrency(value) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function makeElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) {
        element.className = className;
    }
    if (text !== undefined) {
        element.textContent = text;
    }
    return element;
}

function createBubble(role, label) {
    const article = makeElement('article', `message ${role === 'user' ? 'message-user' : 'message-assistant'}`);

    if (role !== 'user') {
        const avatar = makeElement('span', 'message-avatar', 'RU');
        avatar.setAttribute('aria-hidden', 'true');
        article.append(avatar);
    }

    const bubble = makeElement('div', 'message-bubble');
    bubble.append(makeElement('p', 'message-label', label || (role === 'user' ? 'Anda' : 'Asisten')));
    article.append(bubble);
    conversation.append(article);
    scrollToBottom();

    return { article, bubble };
}

function appendMessage(role, text) {
    const { bubble } = createBubble(role);
    bubble.append(makeElement('p', 'message-text', text));
    scrollToBottom();
    return bubble;
}

function appendAssistant(text) {
    return appendMessage('model', text);
}

function addActionButton(container, label, action, value) {
    const button = makeElement('button', 'quick-action', label);
    button.type = 'button';
    button.dataset.action = action;
    if (value !== undefined) {
        button.dataset.value = value;
    }
    container.append(button);
    return button;
}

function addActions(bubble, actions, className = 'message-actions') {
    const container = makeElement('div', className);
    actions.forEach(({ label, action, value }) => addActionButton(container, label, action, value));
    bubble.append(container);
    return container;
}

function formatConsent() {
    return consent.checked ? 'yes' : '';
}

function requireConsent() {
    if (consent.checked) {
        return true;
    }

    status.textContent = 'Setujui penggunaan pesan dan ringkasan dengan mencentang kotak persetujuan terlebih dahulu.';
    consent.focus();
    return false;
}

async function postJson(url, payload) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify(payload),
    });

    let result;
    try {
        result = await response.json();
    } catch {
        throw new Error('Server memberikan respons yang tidak dapat dibaca. Coba lagi.');
    }

    if (!response.ok) {
        throw new Error(result.message || 'Permintaan belum berhasil. Periksa koneksi, lalu coba lagi.');
    }

    return result;
}

async function sendChat(message, alreadyDisplayed = false) {
    if (!requireConsent()) {
        return;
    }

    if (!alreadyDisplayed) {
        appendMessage('user', message);
    }

    chatInput.value = '';
    chatInput.disabled = true;
    sendButton.disabled = true;
    conversation.setAttribute('aria-busy', 'true');
    status.textContent = 'Asisten sedang menyiapkan jawaban...';

    try {
        const result = await postJson(page.dataset.messageUrl, {
            message,
            ai_consent: formatConsent(),
        });
        appendAssistant(result.reply);
        status.textContent = '';
    } catch (error) {
        chatInput.value = message;
        status.textContent = error instanceof TypeError
            ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
            : error.message;
    } finally {
        chatInput.disabled = false;
        sendButton.disabled = false;
        conversation.removeAttribute('aria-busy');
        chatInput.focus();
    }
}

function startSimulation(message = 'Mulai simulasi stok') {
    if (mode === 'collecting' || mode === 'calculating') {
        status.textContent = 'Selesaikan atau batalkan simulasi yang sedang berlangsung terlebih dahulu.';
        return;
    }

    if (!requireConsent()) {
        return;
    }

    if (!hasBusinessLocation) {
        const { bubble } = createBubble('model');
        bubble.append(makeElement('p', 'message-text', 'Atur kabupaten/kota dan kecamatan usaha di Pengaturan sebelum memulai simulasi.'));
        const link = makeElement('a', 'inline-link', 'Buka Pengaturan lokasi');
        link.href = page.dataset.settingsUrl;
        bubble.append(link);
        return;
    }

    mode = 'collecting';
    simulationAnswers = {};
    questionIndex = 0;
    simulationAnalysisRun += 1;
    evaluationAnalysisRun += 1;
    setStep(2);
    appendMessage('user', message);
    appendQuestion();
}

function appendQuestion(errorMessage = '') {
    const question = simulationQuestions[questionIndex];
    if (!question) {
        appendReview();
        return;
    }

    const { bubble } = createBubble('model');
    bubble.append(makeElement('p', 'message-text', errorMessage
        ? `${errorMessage} ${question.prompt}`
        : question.prompt));

    if (question.suggestions) {
        addActions(
            bubble,
            question.suggestions.map((value) => ({
                label: question.type === 'text' ? value : `${value}${question.key === 'order_interval_days' ? ' hari' : ''}`,
                action: 'quick-answer',
                value,
            }))
        );
    }

    chatInput.placeholder = question.type === 'number' || question.type === 'integer'
        ? 'Ketik angka, misalnya 4'
        : 'Tulis jawaban Anda...';
    chatInput.setAttribute('inputmode', question.type === 'number' ? 'decimal' : question.type === 'integer' ? 'numeric' : 'text');
    scrollToBottom();
}

function parseNumber(value) {
    const compact = value.trim().replace(/\s/g, '');
    if (!compact || !/^[\d.,]+$/.test(compact)) {
        return null;
    }

    let normalized = compact;
    if (compact.includes('.') && compact.includes(',')) {
        normalized = compact.replace(/\./g, '').replace(',', '.');
    } else if (compact.includes(',')) {
        normalized = compact.replace(',', '.');
    } else if (/^\d{1,3}(?:\.\d{3})+$/.test(compact)) {
        normalized = compact.replace(/\./g, '');
    }

    const number = Number(normalized);
    return Number.isFinite(number) ? number : null;
}

function parseAnswer(question, value) {
    if (question.type === 'text') {
        const text = value.trim();
        return text && text.length <= question.maxLength ? text : null;
    }

    const number = parseNumber(value);
    if (number === null || number < question.min || number > question.max) {
        return null;
    }
    if (question.type === 'integer' && !Number.isInteger(number)) {
        return null;
    }

    return number;
}

function handleSimulationAnswer(value) {
    const question = simulationQuestions[questionIndex];
    const answer = parseAnswer(question, value);

    if (answer === null) {
        appendMessage('model', question.type === 'text'
            ? `Saya belum menangkap jawaban untuk ${question.label.toLowerCase()}. Coba isi dengan singkat.`
            : `Masukkan angka yang valid untuk ${question.label.toLowerCase()}. Contoh: ${question.type === 'integer' ? '7' : '4 atau 4,5'}.`);
        return;
    }

    appendMessage('user', value.trim());
    simulationAnswers[question.key] = answer;
    questionIndex += 1;

    if (questionIndex < simulationQuestions.length) {
        appendQuestion();
    } else {
        mode = 'review';
        appendReview();
        chatInput.placeholder = 'Anda juga bisa menanyakan sesuatu...';
        chatInput.setAttribute('inputmode', 'text');
    }
}

function appendReview() {
    const { bubble } = createBubble('model');
    bubble.append(makeElement('p', 'message-text', 'Ini ringkasan data yang akan dipakai untuk menghitung simulasi. Periksa kembali sebelum melanjutkan.'));

    const summary = makeElement('dl', 'summary-list');
    simulationQuestions.forEach((question) => {
        const item = makeElement('div', 'summary-item');
        item.append(makeElement('dt', '', question.label));
        const value = simulationAnswers[question.key];
        const formatted = question.key === 'unit_purchase_price'
            ? formatCurrency(value)
            : question.type === 'number' || question.type === 'integer'
                ? formatNumber(value)
                : value;
        item.append(makeElement('dd', '', formatted));
        summary.append(item);
    });
    bubble.append(summary);
    addActions(bubble, [
        { label: 'Hitung simulasi', action: 'calculate' },
        { label: 'Ubah data', action: 'edit-simulation' },
        { label: 'Batalkan', action: 'cancel-simulation' },
    ]);
}

function addMetric(container, label, value, highlighted = false) {
    const metric = makeElement('div', highlighted ? 'result-metric result-metric-highlight' : 'result-metric');
    metric.append(makeElement('span', '', label), makeElement('strong', '', value));
    container.append(metric);
}

function appendSimulationResult(simulation) {
    const { bubble } = createBubble('model');
    bubble.append(makeElement('p', 'message-label', 'Hasil mesin hitung'));
    bubble.append(makeElement('h2', '', 'Ringkasan simulasi'));
    bubble.append(makeElement(
        'p',
        'result-product',
        `${simulation.product} / ${simulation.unit} · ${simulation.district}, ${simulation.regency_city}`
    ));

    const metrics = makeElement('div', 'result-grid');
    addMetric(metrics, 'Titik pesan ulang', `${formatNumber(simulation.reorder_point)} ${simulation.unit}`);
    addMetric(
        metrics,
        'Saran jumlah pesan',
        simulation.recommended_order_quantity === 0
            ? 'Belum perlu pesan'
            : `${formatNumber(simulation.recommended_order_quantity)} ${simulation.unit}`,
        true
    );
    addMetric(metrics, 'Perkiraan biaya beli', formatCurrency(simulation.estimated_cost));
    addMetric(metrics, 'Perkiraan penjualan 7 hari', `${formatNumber(simulation.forecast_units_next_7_days)} ${simulation.unit}`);
    bubble.append(metrics);
    bubble.append(makeElement(
        'p',
        'calculation-note',
        `Stok sasaran ${formatNumber(simulation.target_stock)} ${simulation.unit}. Stok tersedia ${formatNumber(simulation.current_stock)} ${simulation.unit}, stok dalam pengiriman ${formatNumber(simulation.in_transit)} ${simulation.unit}; jumlah pesanan dibulatkan per kemasan ${formatNumber(simulation.pack_size)} ${simulation.unit}. ${simulation.external_data_note}`
    ));

    const analysis = makeElement('div', 'analysis-card');
    analysis.append(makeElement('p', 'message-label', 'Penjelasan Gemini'));
    const analysisText = makeElement('p', 'message-copy', 'Hasil hitung sudah tersedia. Gemini sedang menyiapkan penjelasan.');
    analysis.append(analysisText);
    bubble.append(analysis);

    const actions = addActions(bubble, [
        { label: 'Setujui saran', action: 'decision', value: 'approved' },
        { label: 'Ubah data', action: 'edit-simulation' },
        { label: 'Tolak saran', action: 'decision', value: 'rejected' },
    ]);

    return { analysisText, actions };
}

async function calculateSimulation(button) {
    if (!requireConsent()) {
        return;
    }

    button.disabled = true;
    mode = 'calculating';
    status.textContent = 'Sistem sedang menghitung data usaha...';
    setStep(2);

    let result;
    try {
        result = await postJson(page.dataset.simulationUrl, {
            ...simulationAnswers,
            ai_consent: formatConsent(),
        });
    } catch (error) {
        status.textContent = error instanceof TypeError
            ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
            : error.message;
        button.disabled = false;
        mode = 'review';
        return;
    }

    const { analysisText, actions } = appendSimulationResult(result.simulation);
    mode = 'decision';
    setStep(3);
    status.textContent = 'Perhitungan selesai. Anda dapat meninjau angka sambil menunggu penjelasan.';
    const analysisRun = ++simulationAnalysisRun;

    try {
        const analysis = await postJson(page.dataset.explanationUrl, {
            type: 'simulation',
            ai_consent: formatConsent(),
        });
        if (analysisRun === simulationAnalysisRun) {
            analysisText.textContent = analysis.analysis;
            status.textContent = 'Analisis selesai. Silakan pilih tindakan atau lanjutkan percakapan.';
        }
    } catch (error) {
        if (analysisRun === simulationAnalysisRun) {
            analysisText.textContent = error.message;
            status.textContent = 'Perhitungan tetap tersedia. Penjelasan AI belum dapat dimuat.';
        }
    }

    actions.querySelectorAll('button').forEach((action) => {
        action.disabled = false;
    });
}

function appendEvaluationForm() {
    const { bubble } = createBubble('model');
    bubble.append(makeElement('p', 'message-text', 'Setelah 7 hari, masukkan jumlah barang yang benar-benar terjual. Sistem akan membandingkannya dengan proyeksi.'));

    const form = makeElement('form', 'evaluation-form');
    form.dataset.evaluationForm = 'true';
    const field = makeElement('div', 'evaluation-field');
    const id = `actual-sales-${Date.now()}`;
    const label = makeElement('label', '', 'Penjualan aktual selama 7 hari');
    label.htmlFor = id;
    const input = makeElement('input');
    input.id = id;
    input.name = 'actual_sales';
    input.type = 'text';
    input.inputMode = 'decimal';
    input.placeholder = 'Contoh: 28';
    input.required = true;
    field.append(label, input);
    const submit = makeElement('button', 'primary-button', 'Bandingkan hasil');
    submit.type = 'submit';
    form.append(field, submit);
    bubble.append(form);
    input.focus();
}

async function saveDecision(button) {
    const actionButtons = conversation.querySelectorAll('[data-action="decision"]');
    actionButtons.forEach((actionButton) => {
        actionButton.disabled = true;
    });
    status.textContent = 'Menyimpan keputusan...';

    try {
        const result = await postJson(page.dataset.decisionUrl, {
            decision: button.dataset.value,
        });
        button.closest('.message-actions').hidden = true;
        mode = 'chat';
        setStep(4);
        appendAssistant(result.message);
        appendEvaluationForm();
        status.textContent = '';
    } catch (error) {
        status.textContent = error instanceof TypeError
            ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
            : error.message;
        actionButtons.forEach((actionButton) => {
            actionButton.disabled = false;
        });
    }
}

async function submitEvaluation(form) {
    const field = form.elements.namedItem('actual_sales');
    const actualSales = parseNumber(field.value);

    if (actualSales === null || actualSales < 0) {
        status.textContent = 'Masukkan jumlah penjualan aktual sebagai angka 0 atau lebih.';
        field.focus();
        return;
    }
    if (!requireConsent()) {
        return;
    }

    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    status.textContent = 'Membandingkan proyeksi dengan realisasi...';

    let result;
    try {
        result = await postJson(page.dataset.evaluationUrl, { actual_sales: actualSales });
    } catch (error) {
        status.textContent = error instanceof TypeError
            ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
            : error.message;
        button.disabled = false;
        return;
    }

    form.remove();
    const evaluation = result.evaluation;
    const variance = evaluation.variance_percentage;
    const signedVariance = variance > 0 ? `+${formatNumber(variance)}` : formatNumber(variance);
    const { bubble } = createBubble('model');
    bubble.append(makeElement('p', 'message-label', 'Hasil evaluasi'));
    bubble.append(makeElement('p', 'message-text', `Perbandingan penjualan ${evaluation.product} di ${evaluation.district}, ${evaluation.regency_city} selama tujuh hari.`));

    const metrics = makeElement('div', 'evaluation-grid');
    addMetric(metrics, 'Perkiraan', `${formatNumber(evaluation.forecast_sales)} ${evaluation.unit}`);
    addMetric(metrics, 'Realisasi', `${formatNumber(evaluation.actual_sales)} ${evaluation.unit}`);
    addMetric(metrics, 'Selisih', `${signedVariance}%`, true);
    bubble.append(metrics);

    const analysisCard = makeElement('div', 'analysis-card');
    analysisCard.append(makeElement('p', 'message-label', 'Ringkasan evaluasi'));
    const analysisText = makeElement('p', 'message-copy', 'Sistem menghitung selisih. Gemini sedang menyiapkan penjelasan.');
    analysisCard.append(analysisText);
    bubble.append(analysisCard);
    addActions(bubble, [{ label: 'Mulai simulasi baru', action: 'new-simulation' }]);

    status.textContent = 'Evaluasi selesai dihitung. Gemini sedang menjelaskan hasilnya.';
    const analysisRun = ++evaluationAnalysisRun;

    try {
        const analysis = await postJson(page.dataset.explanationUrl, {
            type: 'evaluation',
            ai_consent: formatConsent(),
        });
        if (analysisRun === evaluationAnalysisRun) {
            analysisText.textContent = analysis.analysis;
            status.textContent = '';
        }
    } catch (error) {
        if (analysisRun === evaluationAnalysisRun) {
            analysisText.textContent = error.message;
            status.textContent = 'Evaluasi tetap tersedia. Penjelasan AI belum dapat dimuat.';
        }
    }
}

const metricLabels = {
    revenue: 'Omzet tercatat',
    cost_of_goods: 'Harga pokok barang terjual',
    gross_profit: 'Laba kotor',
    operating_expenses: 'Biaya operasional',
    net_profit: 'Perkiraan laba bersih',
    product: 'Barang',
    current_stock: 'Stok saat ini',
    in_transit_quantity: 'Stok dalam pengiriman',
    average_daily_sales: 'Rata-rata penjualan harian',
    replenishment_days: 'Waktu pengadaan',
    reorder_point: 'Titik pesan ulang',
    recommended_order_quantity: 'Jumlah saran pemesanan',
    estimated_order_cost: 'Perkiraan biaya pemesanan',
    counted_on: 'Tanggal hitung fisik',
    expected_stock: 'Stok berdasarkan catatan',
    physical_stock: 'Stok hasil hitung fisik',
    unexplained_difference: 'Selisih belum terjelaskan',
    difference_value: 'Nilai selisih berdasarkan harga beli',
    at_risk_quantity: 'Jumlah berisiko',
    at_risk_value: 'Nilai barang berisiko',
    batch_risks: 'Risiko per batch',
    days_of_stock: 'Perkiraan hari stok cukup',
    overstock_threshold_days: 'Ambang stok menumpuk',
    is_overstocked: 'Terindikasi menumpuk',
    suggested_options: 'Pilihan untuk ditinjau',
    initial_capital: 'Modal awal',
    paid_sales: 'Penjualan yang sudah dibayar',
    paid_purchases: 'Pembelian yang sudah dibayar',
    capital_contributions: 'Tambahan modal',
    capital_withdrawals: 'Penarikan modal',
    cash_available: 'Kas berdasarkan catatan',
    capital_tied_in_stock: 'Nilai modal pada stok',
    projected_units: 'Proyeksi penjualan',
    actual_units: 'Realisasi penjualan',
    difference_units: 'Selisih jumlah',
    difference_percentage: 'Selisih proyeksi dan realisasi',
    variance_band: 'Ringkasan selisih',
    recorded_sales_days: 'Hari dengan catatan penjualan',
    calibration_ready: 'Data cukup untuk kalibrasi',
};

const currencyMetricKeys = new Set([
    'revenue',
    'cost_of_goods',
    'gross_profit',
    'operating_expenses',
    'net_profit',
    'estimated_order_cost',
    'difference_value',
    'at_risk_value',
    'initial_capital',
    'paid_sales',
    'paid_purchases',
    'capital_contributions',
    'capital_withdrawals',
    'cash_available',
    'capital_tied_in_stock',
]);

const quantityMetricKeys = new Set([
    'current_stock',
    'in_transit_quantity',
    'average_daily_sales',
    'reorder_point',
    'recommended_order_quantity',
    'expected_stock',
    'physical_stock',
    'unexplained_difference',
    'at_risk_quantity',
    'projected_units',
    'actual_units',
    'difference_units',
]);

function analysisMetricValue(key, value, unit) {
    if (value === null || value === undefined) {
        return 'Belum dapat dihitung dari catatan yang tersedia';
    }
    if (typeof value === 'boolean') {
        return value ? 'Ya' : 'Tidak';
    }
    if (typeof value === 'number') {
        if (currencyMetricKeys.has(key)) {
            return formatCurrency(value);
        }
        if (key === 'difference_percentage') {
            return `${formatNumber(value)}%`;
        }
        const formatted = formatNumber(value);
        return quantityMetricKeys.has(key) && unit
            ? `${formatted} ${unit}${key === 'average_daily_sales' ? ' per hari' : ''}`
            : formatted;
    }
    if (Array.isArray(value)) {
        return value.join(', ');
    }
    return String(value);
}

function addAnalysisList(parent, title, values) {
    if (!Array.isArray(values) || values.length === 0) {
        return;
    }

    parent.append(makeElement('h3', 'analysis-subheading', title));
    const list = makeElement('ul', 'analysis-list');
    values.forEach((value) => list.append(makeElement('li', '', value)));
    parent.append(list);
}

function appendBusinessAnalysis(result, explanation = '', aiError = '', suggestion = null) {
    document.querySelector('#business-analysis-result')?.remove();

    const article = makeElement('article', 'message message-assistant business-analysis-message');
    article.id = 'business-analysis-result';
    const avatar = makeElement('span', 'message-avatar', 'RU');
    avatar.setAttribute('aria-hidden', 'true');
    const bubble = makeElement('div', 'message-bubble business-analysis-bubble');
    bubble.append(makeElement('p', 'message-label', 'Hasil analisis usaha'));
    bubble.append(makeElement('h2', '', result.type_label));

    const productContext = result.product_context;
    if (productContext && productContext.name) {
        bubble.append(makeElement(
            'p',
            'result-product',
            `${productContext.name}${productContext.unit ? ` · ${productContext.unit}` : ''}`
        ));
    }
    bubble.append(makeElement(
        'p',
        'result-product',
        `Periode ${result.period.from}–${result.period.to} · Sumber: ${result.source} · Per ${result.as_of}`
    ));

    const quality = makeElement('div', 'analysis-quality');
    quality.append(
        makeElement('strong', '', `Kualitas data: ${result.quality.status}`),
        makeElement('span', '', `Keyakinan perhitungan: ${result.confidence}`)
    );
    bubble.append(quality);
    addAnalysisList(quality, 'Catatan kualitas', result.quality.warnings);
    addAnalysisList(quality, 'Data yang belum tersedia', result.missing_data);

    if (result.metrics && Object.keys(result.metrics).length > 0) {
        const metrics = makeElement('dl', 'analysis-metrics');
        Object.entries(result.metrics).forEach(([key, value]) => {
            if (key === 'batch_risks' || key === 'suggested_options' || Array.isArray(value)) {
                return;
            }
            const item = makeElement('div', 'analysis-metric');
            item.append(makeElement('dt', '', metricLabels[key] || key.replace(/_/g, ' ')));
            item.append(makeElement('dd', '', analysisMetricValue(key, value, productContext?.unit)));
            metrics.append(item);
        });
        bubble.append(metrics);
    }

    if (Array.isArray(result.metrics?.batch_risks) && result.metrics.batch_risks.length > 0) {
        const riskList = makeElement('div', 'analysis-risks');
        riskList.append(makeElement('h3', 'analysis-subheading', 'Status batch'));
        result.metrics.batch_risks.forEach((batch) => {
            const name = batch.batch_code || 'Batch tanpa kode';
            const statusText = batch.at_risk === null
                ? 'Belum bisa ditaksir tanpa catatan penjualan'
                : batch.at_risk
                    ? 'Perlu ditinjau'
                    : 'Belum terindikasi berisiko';
            const item = makeElement(
                'p',
                'analysis-risk',
                `${name} · ${analysisMetricValue('at_risk_quantity', batch.quantity, productContext?.unit)} · kedaluwarsa ${batch.expires_on} · ${statusText}`
            );
            riskList.append(item);
        });
        bubble.append(riskList);
    }

    addAnalysisList(bubble, 'Pilihan yang dapat ditinjau', result.metrics?.suggested_options);

    if (Array.isArray(result.scenarios) && result.scenarios.length > 0) {
        const scenarios = makeElement('section', 'analysis-scenarios');
        scenarios.append(makeElement('h3', 'analysis-subheading', 'Tiga skenario asumsi'));
        result.scenarios.forEach((scenario) => {
            const card = makeElement('div', 'scenario-item');
            card.append(makeElement('strong', '', scenario.label));
            card.append(makeElement('p', '', scenario.assumption));
            Object.entries(scenario).forEach(([key, value]) => {
                if (['label', 'assumption', 'key', 'factor'].includes(key) || value === null) {
                    return;
                }
                card.append(makeElement(
                    'p',
                    '',
                    `${metricLabels[key] || key.replace(/_/g, ' ')}: ${analysisMetricValue(key, value, productContext?.unit)}`
                ));
            });
            scenarios.append(card);
        });
        scenarios.append(makeElement('p', 'field-help', result.scenario_note));
        bubble.append(scenarios);
    } else {
        bubble.append(makeElement('p', 'calculation-note', result.scenario_note));
    }

    const steps = makeElement('details', 'analysis-steps');
    const stepsSummary = makeElement('summary', '', 'Lihat catatan proses analisis');
    steps.append(stepsSummary);
    const stepsList = makeElement('ol', 'analysis-step-list');
    result.steps.forEach((step) => {
        const item = makeElement('li');
        item.append(makeElement('strong', '', step.title));
        item.append(makeElement('p', '', step.note));
        stepsList.append(item);
    });
    steps.append(stepsList);
    bubble.append(steps);

    const sources = makeElement('ul', 'analysis-sources');
    result.sources.forEach((source) => {
        sources.append(makeElement('li', '', `${source.name} · ${source.date}`));
    });
    bubble.append(sources);

    const explanationCard = makeElement('div', 'analysis-card');
    explanationCard.append(makeElement('p', 'message-label', 'Penjelasan Gemini'));
    explanationCard.append(makeElement(
        'p',
        'message-copy',
        explanation || aiError || 'Hasil dihitung oleh sistem. Ringkasan AI belum tersedia.'
    ));
    bubble.append(explanationCard);

    if (suggestion && suggestion.status === 'pending') {
        const suggestionPanel = makeElement('section', 'suggestion-panel');
        suggestionPanel.dataset.suggestionId = suggestion.id;
        suggestionPanel.append(makeElement('p', 'message-label', 'Saran berstatus menunggu'));
        suggestionPanel.append(makeElement('p', 'message-copy suggestion-body', suggestion.body));
        suggestionPanel.append(makeElement('p', 'field-help', 'Saran ini belum diterapkan. Pilih tindakan jika sudah meninjau hasilnya.'));
        addActions(suggestionPanel, [
            { label: 'Setujui saran', action: 'suggestion-decision', value: 'approved' },
            { label: 'Tolak saran', action: 'suggestion-decision', value: 'rejected' },
        ]);
        const reviseForm = makeElement('form', 'suggestion-revision-form');
        reviseForm.dataset.suggestionForm = 'true';
        const field = makeElement('div', 'settings-field');
        const id = `suggestion-note-${suggestion.id}`;
        const label = makeElement('label', '', 'Catatan perubahan');
        label.htmlFor = id;
        const textarea = makeElement('textarea');
        textarea.id = id;
        textarea.name = 'user_note';
        textarea.maxLength = 2000;
        textarea.placeholder = 'Jelaskan bagian yang ingin diubah...';
        field.append(label, textarea);
        const submit = makeElement('button', 'secondary-button', 'Simpan catatan perubahan');
        submit.type = 'submit';
        reviseForm.append(field, submit);
        suggestionPanel.append(reviseForm);
        bubble.append(suggestionPanel);
    }

    article.append(avatar, bubble);
    conversation.append(article);
    scrollToBottom();
}

if (analysisForm) {
    const productRequiredTypes = new Set([
        'stockout_lost_sales',
        'stock_discrepancy',
        'expiry_overstock',
        'forecast_variance',
    ]);

    const updateAnalysisProductRequirement = () => {
        analysisProductSelect.required = productRequiredTypes.has(analysisTypeSelect.value);
    };

    const resetLimitedDataConfirmation = (event) => {
        if (event.target === limitedDataCheck) {
            return;
        }

        analysisForm.dataset.needsConfirmation = 'false';
        limitedDataCheck.checked = false;
        limitedDataCheck.closest('.limited-data-check').hidden = true;
        analysisForm.querySelector('button[type="submit"]').textContent = 'Jalankan analisis';
    };

    analysisTypeSelect.addEventListener('change', updateAnalysisProductRequirement);
    updateAnalysisProductRequirement();
    analysisForm.addEventListener('input', resetLimitedDataConfirmation);
    analysisForm.addEventListener('change', resetLimitedDataConfirmation);

    analysisForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!requireConsent()) {
            return;
        }
        if (analysisForm.dataset.needsConfirmation === 'true' && !limitedDataCheck.checked) {
            status.textContent = 'Tinjau catatan kualitas, lalu centang persetujuan untuk melanjutkan dengan data terbatas.';
            limitedDataCheck.focus();
            return;
        }

        const submit = analysisForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        status.textContent = 'Sistem sedang memeriksa catatan usaha...';
        const formData = new FormData(analysisForm);
        const payload = Object.fromEntries(formData.entries());
        payload.ai_consent = formatConsent();
        payload.continue_with_limited_data = limitedDataCheck.checked ? '1' : '0';

        try {
            const response = await postJson(page.dataset.analysisUrl, payload);
            appendBusinessAnalysis(
                response.analysis,
                response.explanation || '',
                response.ai_error || '',
                response.suggestion || null
            );
            analysisForm.dataset.needsConfirmation = response.needs_confirmation ? 'true' : 'false';
            limitedDataCheck.closest('.limited-data-check').hidden = !response.needs_confirmation;
            submit.textContent = response.needs_confirmation
                ? 'Lanjutkan meski data terbatas'
                : 'Jalankan analisis';
            if (response.needs_confirmation) {
                status.textContent = response.message;
            } else if (response.ai_error) {
                status.textContent = response.ai_error;
            } else {
                status.textContent = 'Analisis selesai. Tinjau hasil dan tentukan tindakan untuk saran.';
            }
        } catch (error) {
            status.textContent = error instanceof TypeError
                ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
                : error.message;
        } finally {
            submit.disabled = false;
        }
    });
}

conversation.addEventListener('click', async (event) => {
    const button = event.target.closest('button[data-action]');
    if (!button || button.disabled) {
        return;
    }

    switch (button.dataset.action) {
        case 'begin-simulation':
            startSimulation();
            break;
        case 'chat-prompt':
            chatInput.value = button.dataset.prompt;
            chatForm.requestSubmit();
            break;
        case 'quick-answer':
            chatInput.value = button.dataset.value;
            chatForm.requestSubmit();
            break;
        case 'calculate':
            await calculateSimulation(button);
            break;
        case 'edit-simulation':
            button.closest('.message-actions').hidden = true;
            startSimulation('Saya ingin mengubah data simulasi.');
            break;
        case 'cancel-simulation':
            mode = 'chat';
            setStep(1);
            appendAssistant('Baik, simulasi dibatalkan. Silakan lanjutkan percakapan atau mulai lagi kapan saja.');
            status.textContent = '';
            break;
        case 'decision':
            await saveDecision(button);
            break;
        case 'new-simulation':
            await startNewSimulation(button);
            break;
        case 'suggestion-decision':
            await decideBusinessSuggestion(button);
            break;
    }
});

chatForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const message = chatInput.value.trim();

    if (!message) {
        status.textContent = 'Tulis pesan sebelum mengirim.';
        chatInput.focus();
        return;
    }

    if (mode === 'collecting') {
        chatInput.value = '';
        handleSimulationAnswer(message);
        return;
    }

    await sendChat(message);
});

conversation.addEventListener('submit', async (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.dataset.suggestionForm === 'true') {
        event.preventDefault();
        await saveSuggestionRevision(form);
        return;
    }
    if (!(form instanceof HTMLFormElement) || form.dataset.evaluationForm !== 'true') {
        return;
    }

    event.preventDefault();
    await submitEvaluation(form);
});

async function startNewSimulation(button) {
    button.disabled = true;
    status.textContent = 'Menghapus simulasi sebelumnya...';

    try {
        await postJson(page.dataset.resetUrl, {});
        window.location.reload();
    } catch (error) {
        status.textContent = error instanceof TypeError
            ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
            : error.message;
        button.disabled = false;
    }
}

async function decideBusinessSuggestion(button) {
    const panel = button.closest('[data-suggestion-id]');
    const url = page.dataset.suggestionDecisionUrl.replace('/0/decision', `/${panel.dataset.suggestionId}/decision`);
    panel.querySelectorAll('button').forEach((item) => {
        item.disabled = true;
    });
    try {
        const result = await postJson(url, { decision: button.dataset.value });
        panel.replaceChildren(makeElement('p', 'settings-status', result.message));
        status.textContent = result.message;
    } catch (error) {
        status.textContent = error instanceof TypeError
            ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
            : error.message;
        panel.querySelectorAll('button').forEach((item) => {
            item.disabled = false;
        });
    }
}

async function saveSuggestionRevision(form) {
    if (!requireConsent()) {
        return;
    }

    const panel = form.closest('[data-suggestion-id]');
    const note = form.elements.namedItem('user_note').value.trim();
    if (!note) {
        status.textContent = 'Tulis catatan perubahan terlebih dahulu.';
        form.elements.namedItem('user_note').focus();
        return;
    }

    const url = page.dataset.suggestionRevisionUrl.replace('/0/revise', `/${panel.dataset.suggestionId}/revise`);
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const result = await postJson(url, {
            user_note: note,
            ai_consent: formatConsent(),
        });
        panel.querySelector('.suggestion-body').textContent = result.body;
        status.textContent = result.message;
        form.reset();
    } catch (error) {
        status.textContent = error instanceof TypeError
            ? 'Tidak dapat menghubungi server. Periksa koneksi, lalu coba lagi.'
            : error.message;
    } finally {
        button.disabled = false;
    }
}
