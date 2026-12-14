import { Controller } from '@hotwired/stimulus';

/* Panel: szuka współrzędnych miejscowości w OWM Geocoding API i wpisuje je do formularza (WF-33). */
export default class extends Controller {
    static targets = ['name', 'country', 'region', 'lat', 'lng', 'results'];
    static values = { url: String, empty: String, error: String };

    async search() {
        const q = this.nameTarget.value.trim();
        if (!q) {
            this.nameTarget.focus();
            return;
        }
        const url = `${this.urlValue}?${new URLSearchParams({ q, country: this.countryTarget.value })}`;
        let results;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) throw new Error();
            ({ results } = await res.json());
        } catch {
            return this.message(this.errorValue);
        }
        if (!results.length) return this.message(this.emptyValue);
        if (results.length === 1) return this.pick(results[0]);

        this.resultsTarget.replaceChildren(...results.map((r) => {
            const li = document.createElement('li');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'act';
            btn.textContent = `${r.name}${r.region ? `, ${r.region}` : ''} `;
            const coords = document.createElement('small');
            coords.textContent = `${r.lat}, ${r.lng}`;
            btn.append(coords);
            btn.addEventListener('click', () => this.pick(r));
            li.append(btn);
            return li;
        }));
    }

    pick(r) {
        this.latTarget.value = r.lat;
        this.lngTarget.value = r.lng;
        // Regionu nie wpisujemy: OWM podaje inne nazwy („West Pomeranian Voivodeship”) niż mapa i ostrzeżenia.
        this.resultsTarget.replaceChildren();
    }

    message(text) {
        const li = document.createElement('li');
        li.textContent = text;
        this.resultsTarget.replaceChildren(li);
    }
}
