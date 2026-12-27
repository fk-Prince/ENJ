import type { Map as LeafletMap } from 'leaflet';

/** Puts a map in the box. Leaflet is only loaded when a map is needed. */
export const startMap = async (box: () => HTMLElement | undefined, center: Spot | [number, number], zoom: number) => {
  const leaflet = await import('leaflet').then((module) => module.default ?? module);
  const element = box();
  if (!element) return;
  const map = leaflet.map(element, { attributionControl: false, scrollWheelZoom: false }).setView(center, zoom);
  leaflet.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
  // Zooming with the wheel only after a click, so scrolling the page doesn't get stuck on the map.
  map.on('click', () => map.scrollWheelZoom.enable());
  map.on('mouseout', () => map.scrollWheelZoom.disable());
  const resize = new ResizeObserver(() => map.invalidateSize());
  resize.observe(element);
  map.on('unload', () => resize.disconnect());
  return { leaflet, map };
};

export const addPin = (leaflet: typeof import('leaflet'), map: LeafletMap, spot: Spot, draggable = false) => {
  const icon = leaflet.divIcon({
    className: '',
    html: '<svg viewBox="0 0 28 38" width="28" height="38" aria-hidden="true"><path d="M14 37C14 37 26 22.500 26 13.500A12 12 0 0 0 2 13.500C2 22.500 14 37 14 37Z" fill="currentColor" stroke="white" stroke-width="2"/><circle cx="14" cy="13.500" r="4.500" fill="white"/></svg>',
    iconSize: [28, 38],
    iconAnchor: [14, 37],
  });
  return leaflet.marker(spot, { icon, draggable, keyboard: false, interactive: draggable }).addTo(map);
};
