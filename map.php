<?php
require_once __DIR__ . '/includes/app_bootstrap.php';
include 'includes/db.php';
include 'lang_loader.php';
$page_title = __('page_title_map', 'JoyNest Map');
include 'header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<style>
.map-page{display:grid;gap:22px}.map-shell{padding:24px}.map-toolbar{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-top:18px}.filter-btn,.map-shell input{min-height:50px;border-radius:16px;border:1px solid var(--shell-line);background:var(--shell-card-strong);color:var(--shell-text);font-weight:700}.filter-btn{padding:0 16px}.filter-btn.active{background:linear-gradient(135deg,var(--shell-brand),var(--shell-brand-2));color:#fff;border-color:transparent}.map-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:16px}.joy-map{height:620px;border-radius:24px;overflow:hidden;border:1px solid var(--shell-line);box-shadow:var(--shell-shadow)}.joy-popup h4{margin:0 0 8px;font-family:'Sora',sans-serif;font-size:1rem}.joy-popup p{margin:4px 0;color:#5d5574}.map-legend{display:flex;gap:12px;flex-wrap:wrap;margin-top:18px}.map-legend span{display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;background:var(--shell-card-strong);border:1px solid var(--shell-line);font-weight:700}.map-dot{width:12px;height:12px;border-radius:50%}.marker-pin{width:18px;height:18px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);border:2px solid rgba(255,255,255,.8)}.marker-pin::after{content:'';position:absolute;width:8px;height:8px;border-radius:50%;background:#fff;top:3px;left:3px}.marker-wrap{position:relative;width:18px;height:18px}.marker-available{background:#37c68b}.marker-booked{background:#ff6b6b}.marker-pending{background:#f6a63c}.marker-all{background:#8d5bff}
</style>
<div class="page-shell map-page">
  <section class="section-card page-hero">
    <span class="info-pill"><i class="fas fa-map-location-dot"></i> <?= htmlspecialchars(__('live_discovery', 'Live discovery')) ?></span>
    <h2 class="hero-title"><?= htmlspecialchars(__('map_hero_title', 'Explore JoyNest homes on a clearer live map.')) ?></h2>
    <p class="hero-text"><?= htmlspecialchars(__('map_hero_text', 'Markers now stand out better, nearby filtering is easier to use, and tenants can see house status directly before opening a listing.')) ?></p>
  </section>
  <section class="section-card map-shell">
    <div class="map-toolbar">
      <button class="filter-btn active" data-status="all"><?= htmlspecialchars(__('all_homes', 'All Homes')) ?></button>
      <button class="filter-btn" data-status="available"><?= htmlspecialchars(__('available', 'Available')) ?></button>
      <button class="filter-btn" data-status="booked"><?= htmlspecialchars(__('booked', 'Booked')) ?></button>
      <button class="filter-btn" data-status="pending"><?= htmlspecialchars(__('pending', 'Pending')) ?></button>
      <input type="number" id="radiusInput" min="1" max="100" value="10" placeholder="<?= htmlspecialchars(__('radius_km', 'Radius km')) ?>">
    </div>
    <div class="map-actions">
      <button class="btn-brand" id="locateBtn"><i class="fas fa-location-crosshairs"></i><?= htmlspecialchars(__('use_my_location', 'Use my location')) ?></button>
      <a class="btn-brand-outline" href="houses.php"><i class="fas fa-building"></i><?= htmlspecialchars(__('browse_listings', 'Browse listings')) ?></a>
    </div>
    <div class="map-legend">
      <span><i class="map-dot" style="background:#37c68b"></i><?= htmlspecialchars(__('available', 'Available')) ?></span>
      <span><i class="map-dot" style="background:#ff6b6b"></i><?= htmlspecialchars(__('booked', 'Booked')) ?></span>
      <span><i class="map-dot" style="background:#f6a63c"></i><?= htmlspecialchars(__('pending', 'Pending')) ?></span>
      <span><i class="map-dot" style="background:#8d5bff"></i><?= htmlspecialchars(__('all_homes', 'All Homes')) ?></span>
    </div>
    <div id="map" class="joy-map"></div>
  </section>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const map = L.map('map').setView([-6.7924, 39.2083], 11);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
let markersLayer = L.layerGroup().addTo(map);
let currentFilter = 'all';
let currentLat = null;
let currentLng = null;
let userMarker = null;
const mapText = {
  status: <?= json_encode(__('status', 'Status')) ?>,
  priceFallback: <?= json_encode(__('contact_owner', 'Contact owner')) ?>,
  viewHouse: <?= json_encode(__('view_house', 'View house')) ?>,
  userLocation: <?= json_encode(__('you_are_here', 'You are here')) ?>
};

function markerHtml(type) {
  return `<div class="marker-wrap"><div class="marker-pin marker-${type}"></div></div>`;
}

function markerIcon(type) {
  return L.divIcon({ className: '', html: markerHtml(type), iconSize: [18, 18], iconAnchor: [9, 18], popupAnchor: [0, -14] });
}

async function loadMarkers() {
  const radius = document.getElementById('radiusInput').value || 10;
  const params = new URLSearchParams({ status: currentFilter, radius });
  if (currentLat !== null && currentLng !== null) {
    params.set('lat', currentLat);
    params.set('lng', currentLng);
  }
  const res = await fetch('map_data.php?' + params.toString());
  const payload = await res.json();
  markersLayer.clearLayers();
  if (!payload.data) return;
  payload.data.forEach((house) => {
    const type = house.status_name || 'all';
    const marker = L.marker([house.latitude, house.longitude], { icon: markerIcon(type) });
    marker.bindPopup(`<div class="joy-popup"><h4>${house.title}</h4><p>${mapText.status}: ${house.status_name}</p><p>Price: ${house.price ? Number(house.price).toLocaleString() + ' TZS' : mapText.priceFallback}</p><p><a href="view_house.php?id=${house.id}">${mapText.viewHouse}</a></p></div>`);
    markersLayer.addLayer(marker);
  });
}

document.querySelectorAll('.filter-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.filter-btn').forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');
    currentFilter = btn.dataset.status;
    loadMarkers();
  });
});

document.getElementById('radiusInput').addEventListener('change', loadMarkers);
document.getElementById('locateBtn').addEventListener('click', () => {
  if (!navigator.geolocation) return;
  navigator.geolocation.getCurrentPosition((pos) => {
    currentLat = pos.coords.latitude;
    currentLng = pos.coords.longitude;
    map.setView([currentLat, currentLng], 13);
    if (userMarker) map.removeLayer(userMarker);
    userMarker = L.circleMarker([currentLat, currentLng], { radius: 10, fillColor: '#8d5bff', color: '#fff', weight: 3, fillOpacity: 1 }).addTo(map).bindPopup(mapText.userLocation);
    loadMarkers();
  });
});
loadMarkers();
</script>
<?php include 'footer.php'; ?>

