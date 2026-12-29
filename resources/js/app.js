import Alpine from 'alpinejs';

const token = document.querySelector('meta[name="csrf-token"]').content;

async function request(method, url, body) {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new Error(response.status === 419 ? 'Stranica je predugo otvorena. Osvježi je i pokušaj ponovno.' : 'Nije uspjelo. Pokušaj ponovno.');
    }

    return response.json();
}

// Znak čekanja. CSS ga pokaže tek poslije kratkog čekanja, pa se kod brzog odgovora ne vidi.
const loading = {
    box: document.getElementById('cekanje'),
    timer: 0,
    show(text, full = false) {
        clearTimeout(this.timer);
        this.box.dataset.on = full ? 'full' : 'small';
        this.box.querySelector('p').textContent = text;
        // Prekinuto učitavanje ne javlja grešku, a kupac ne smije ostati iza zavjese.
        this.timer = setTimeout(() => this.hide(), full ? 30000 : 12000);
    },
    hide() {
        clearTimeout(this.timer);
        delete this.box.dataset.on;
        this.box.querySelector('p').textContent = '';
    },
};

addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');

    if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if ((link.target && link.target !== '_self') || link.hasAttribute('download') || link.origin !== location.origin) return;
    if (link.hash && link.pathname + link.search === location.pathname + location.search) return;

    loading.show('Učitavam');
});

addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    const text = event.target.dataset.loading;
    loading.show(text ?? 'Učitavam', Boolean(text));
});

// Povratak na prethodnu stranicu vraća je onakvu kakva je ostavljena.
addEventListener('pageshow', () => loading.hide());

Alpine.store('cart', {
    open: false,
    error: '',
    data: { count: 0, lines: [], progress: 0, message: '', total: '' },

    init() {
        this.run('GET');
    },
    toggle() {
        this.open = !this.open;
    },
    async run(method, body) {
        try {
            this.data = await request(method, '/kosarica', body);
            this.error = '';
        } catch (error) {
            this.error = error.message;
        }
    },
    async add(id, quantity = 1) {
        loading.show('Dodajem u košaricu');
        await this.run('POST', { id, quantity });
        loading.hide();
        this.open = true;
    },
    async update(id, quantity) {
        await this.run('PATCH', { id, quantity });
        window.dispatchEvent(new CustomEvent('cart-changed'));
    },
});

Alpine.data('search', (url, term) => ({
    term,
    hits: [],
    open: false,
    empty: false,
    async load() {
        const term = this.term.trim();

        if (term.length < 2) {
            this.hits = [];
            this.open = this.empty = false;
            return;
        }

        const hits = await request('GET', `${url}?q=${encodeURIComponent(term)}`).catch(() => []);

        // Sporiji stari odgovor ne smije pregaziti noviji.
        if (term === this.term.trim()) {
            this.hits = hits;
            this.open = hits.length > 0;
            this.empty = hits.length === 0;
        }
    },
}));

Alpine.data('codeCheck', (codes) => ({
    value: '',
    get normalized() {
        return this.value.toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, '');
    },
    get state() {
        if (this.normalized.length < 3) return 'idle';
        return codes.includes(this.normalized) ? 'yes' : 'no';
    },
}));

window.Alpine = Alpine;
// Glavni banner. Listanje je običan pomak u stranu, pa prst radi i bez ovoga.
Alpine.data('slider', () => ({
    index: 0,
    count: 0,
    playing: false,
    held: false,
    timer: 0,
    init() {
        this.count = this.$refs.track.children.length;
        this.playing = this.count > 1 && !matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.timer = setInterval(() => this.playing && !this.held && !document.hidden && this.go(this.index + 1), 6000);
    },
    destroy() {
        clearInterval(this.timer);
    },
    go(index) {
        const track = this.$refs.track;
        track.scrollTo({ left: ((index + this.count) % this.count) * track.clientWidth, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
    },
    // Tko sam lista, više mu se slike ne mijenjaju same.
    pick(index) {
        this.playing = false;
        this.go(index);
    },
    track() {
        this.index = Math.round(this.$refs.track.scrollLeft / this.$refs.track.clientWidth);
    },
}));

Alpine.start();
