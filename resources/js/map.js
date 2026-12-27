import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import iconUrl from 'leaflet/dist/images/marker-icon.png';
import iconRetinaUrl from 'leaflet/dist/images/marker-icon-2x.png';
import shadowUrl from 'leaflet/dist/images/marker-shadow.png';

delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({ iconUrl, iconRetinaUrl, shadowUrl });

const container = document.getElementById('map');

/**
 * Builds the popup with DOM nodes: names and addresses come from users,
 * so they must never be interpreted as HTML.
 */
function popup(space) {
    const element = document.createElement('div');
    element.className = 'space-popup';

    const title = document.createElement('h3');
    title.textContent = space.name;
    element.append(title);

    const lines = [space.address, `${space.price} / heure`, `${space.capacity} personnes`];
    for (const line of lines.filter(Boolean)) {
        const paragraph = document.createElement('p');
        paragraph.textContent = line;
        element.append(paragraph);
    }

    const link = document.createElement('a');
    link.href = space.url;
    link.textContent = 'Voir les disponibilités';
    element.append(link);

    return element;
}

if (container) {
    const map = L.map(container).setView([46.603354, 1.888334], 6);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19,
    }).addTo(map);

    const markers = JSON.parse(container.dataset.markers).map((space) =>
        L.marker([space.latitude, space.longitude], { alt: space.name }).addTo(map).bindPopup(popup(space)),
    );

    if (markers.length > 0) {
        map.fitBounds(L.featureGroup(markers).getBounds().pad(0.1));
    }
}
