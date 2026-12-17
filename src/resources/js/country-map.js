import L from "leaflet";
import "leaflet/dist/leaflet.css";

const mapElement = document.getElementById("map");

if (mapElement) {
    const map = L.map("map");
    const locations = [...document.querySelectorAll(".js-capital")]
        .filter((element) => element.dataset.lat !== "" && element.dataset.lng !== "")
        .map((element) => ({
            name: element.dataset.name,
            lat: Number(element.dataset.lat),
            lng: Number(element.dataset.lng),
        }))
        .filter((location) =>
            Number.isFinite(location.lat) && Number.isFinite(location.lng),
        );

    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        attribution: "&copy; OpenStreetMap contributors",
        maxZoom: 19,
    }).addTo(map);

    const markers = [];

    locations.forEach((location) => {
        const marker = L.marker([location.lat, location.lng]).addTo(map);

        const popup = document.createElement("div");

        const title = document.createElement("strong");
        title.textContent = location.name;

        popup.appendChild(title);

        marker.bindPopup(popup);

        markers.push(marker);
    });

    if (markers.length > 0) {
        const group = L.featureGroup(markers);

        map.fitBounds(group.getBounds(), {
            padding: [30, 30],
            maxZoom: 13,
        });
    } else {
        map.setView([0, -160], 2);
    }
}
