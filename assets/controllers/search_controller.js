import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';

/*
 * Wyszukiwarka miejscowości z podpowiedziami (WF-01..WF-04).
 * Po wybraniu miejscowości wysyła zdarzenie "city:select" — na stronie z mapą
 * łapie je map_controller (lot do miejscowości + okienko z pogodą),
 * na innych stronach przechodzimy na mapę z ?city=ID.
 */
export default class extends Controller {
    static targets = ['input', 'list'];
    static values = {
        suggestUrl: String,
        homeUrl: String,
        emptyText: String,
        minLength: { type: Number, default: 2 },
    };

    connect() {
        this.items = [];
        this.active = -1;
        this.timer = null;
        this.abort = null;
    }

    disconnect() {
        clearTimeout(this.timer);
        this.abort?.abort();
    }

    input() {
        clearTimeout(this.timer);
        const q = this.inputTarget.value.trim();
        if (q.length < this.minLengthValue) {
            this.close();
            return;
        }
        // Mały debounce — podpowiedzi mają się pojawić w < 1 s (WNF-04).
        this.timer = setTimeout(() => this.fetchSuggestions(q), 150);
    }

    async fetchSuggestions(q) {
        this.abort?.abort();
        this.abort = new AbortController();
        try {
            const url = `${this.suggestUrlValue}?q=${encodeURIComponent(q)}`;
            const res = await fetch(url, { signal: this.abort.signal, headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            this.items = await res.json();
            this.active = this.items.length ? 0 : -1;
            this.render();
        } catch (e) {
            if (e.name !== 'AbortError') console.error(e);
        }
    }

    render() {
        const list = this.listTarget;
        list.innerHTML = '';
        if (!this.items.length) {
            const li = document.createElement('li');
            li.className = 'suggestions__empty';
            li.textContent = this.emptyTextValue; // WF-04
            list.append(li);
        }
        this.items.forEach((c, i) => {
            const li = document.createElement('li');
            li.id = `city-option-${c.id}`;
            li.className = 'suggestions__item';
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', i === this.active ? 'true' : 'false');
            const name = document.createElement('span');
            name.className = 'suggestions__name';
            name.textContent = c.name;
            const meta = document.createElement('small');
            meta.textContent = `${c.region}, ${c.countryLabel}`;
            li.append(name, meta);
            // mousedown zamiast click, żeby zdążyć przed blur pola
            li.addEventListener('mousedown', (e) => {
                e.preventDefault();
                this.choose(i);
            });
            list.append(li);
        });
        list.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
        this.updateActive();
    }

    keydown(e) {
        if (this.listTarget.hidden) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!this.items.length) return;
            const d = e.key === 'ArrowDown' ? 1 : -1;
            this.active = (this.active + d + this.items.length) % this.items.length;
            this.updateActive();
        } else if (e.key === 'Escape') {
            this.close();
        }
    }

    submit(e) {
        // Enter przy otwartej liście wybiera zaznaczoną podpowiedź; bez JS formularz idzie na /search.
        if (!this.listTarget.hidden && this.active >= 0) {
            e.preventDefault();
            this.choose(this.active);
        }
    }

    blur() {
        setTimeout(() => this.close(), 120);
    }

    updateActive() {
        [...this.listTarget.querySelectorAll('[role=option]')].forEach((el, i) => {
            el.setAttribute('aria-selected', i === this.active ? 'true' : 'false');
        });
        const current = this.items[this.active];
        if (current) this.inputTarget.setAttribute('aria-activedescendant', `city-option-${current.id}`);
        else this.inputTarget.removeAttribute('aria-activedescendant');
    }

    choose(i) {
        const city = this.items[i];
        if (!city) return;
        this.inputTarget.value = city.name;
        this.close();
        this.inputTarget.blur();

        const event = new CustomEvent('city:select', { detail: city, cancelable: true });
        window.dispatchEvent(event);
        // Nikt nie obsłużył (brak mapy na stronie) → przejdź na mapę z otwartą miejscowością.
        if (!event.defaultPrevented) {
            Turbo.visit(`${this.homeUrlValue}?city=${city.id}`);
        }
    }

    close() {
        this.listTarget.hidden = true;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
    }
}
