(() => {
  const page = document.body.dataset.page;
  const menu = document.querySelector('#menuButton');
  menu?.addEventListener('click', () => document.querySelector('#sidebar')?.classList.toggle('open'));

  const categoryColor = {low:'#64af94', moderate:'#d5a040', high:'#d57855', very_high:'#b74d58', insufficient_data:'#9eabad'};
  if (page === 'map' && window.L) {
    const map = L.map('riskMap', {scrollWheelZoom:false}).setView([39,74], 3);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:7, attribution:'© OpenStreetMap contributors'}).addTo(map);
    let boundaries;
    const detail = document.querySelector('#mapDetail');
    const showRegionDetail = properties => {
      const add = (tag, text, className = '') => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        element.textContent = text;
        detail.append(element);
        return element;
      };
      const addItem = (label, value) => {
        const item = document.createElement('div');
        item.className = 'map-detail-item';
        const labelElement = document.createElement('span');
        const valueElement = document.createElement('b');
        labelElement.textContent = label;
        valueElement.textContent = value;
        item.append(labelElement, valueElement);
        detail.append(item);
      };
      const probability = properties.probability === null ? 'No estimate available' : (Number(properties.probability) * 100).toFixed(1) + '%';
      detail.replaceChildren();
      add('span', properties.country.toUpperCase(), 'kicker');
      add('h2', properties.name);
      addItem('Data availability', properties.status);
      addItem('Chance of daily high ≥30°C', probability);
      addItem('Risk category', properties.category.replaceAll('_', ' '));
      addItem('Estimated average daily high', properties.estimated_maximum_temperature_c === null ? 'No estimate available' : Number(properties.estimated_maximum_temperature_c).toFixed(1) + '°C');
      addItem('Target date', properties.prediction_date || document.querySelector('#mapDate').value);
      addItem('Input basis', properties.input_source === 'historical_reanalysis_climatology' ? '2000–2025 ERA5-Land seasonal pattern' : 'No model output loaded');
      addItem('Model', properties.model_version || 'No 2027 model result loaded');
    };
    const showMapError = () => {
      detail.replaceChildren();
      const label = document.createElement('span');
      const title = document.createElement('h2');
      const box = document.createElement('div');
      const icon = document.createElement('span');
      const strong = document.createElement('b');
      const copy = document.createElement('p');
      label.className = 'kicker'; label.textContent = 'MAP UNAVAILABLE';
      title.textContent = 'Could not load regions';
      box.className = 'empty-state compact'; icon.textContent = '!'; strong.textContent = 'Session or data service unavailable';
      copy.textContent = 'Refresh after signing in again. No map values have been substituted.';
      box.append(icon, strong, copy); detail.append(label, title, box);
    };
    const draw = async () => {
      const continent = document.querySelector('#mapContinent').value;
      const country = document.querySelector('#mapCountry').value;
      const targetDate = document.querySelector('#mapDate').value;
      const url = new URL(window.ClimateRisk.regionsUrl, window.location.origin);
      if (continent) url.searchParams.set('continent', continent);
      if (country) url.searchParams.set('country', country);
      if (targetDate) url.searchParams.set('date', targetDate);
      try {
        const [payload, source] = await Promise.all([
          fetch(url, {headers:{Accept:'application/json'}}).then(response => response.ok ? response.json() : Promise.reject()),
          fetch(window.ClimateRisk.boundariesUrl).then(response => response.ok ? response.json() : Promise.reject()),
        ]);
        const regions = Object.fromEntries(payload.features.map(feature => [feature.properties.iso, feature.properties]));
        boundaries?.remove();
        boundaries = L.geoJSON(source, {
          filter: feature => Boolean(regions[feature.properties.ISO_A3]),
          style: feature => {
            const properties = regions[feature.properties.ISO_A3];
            return {color:'#fff',weight:1.25,fillColor:categoryColor[properties.category] || categoryColor.insufficient_data,fillOpacity:.82};
          },
          onEachFeature: (feature, layer) => layer.on('click', () => showRegionDetail(regions[feature.properties.ISO_A3])),
        }).addTo(map);
        if (boundaries.getBounds().isValid()) map.fitBounds(boundaries.getBounds(), {padding:[25,25], maxZoom:5});
      } catch {
        showMapError();
      }
    };
    ['#mapDate','#mapContinent','#mapCountry'].forEach(id => document.querySelector(id)?.addEventListener('change', draw));
    draw();
  }

  if (page === 'analysis') {
    let chart;
    document.querySelector('#loadSeries')?.addEventListener('click', async () => {
      const regionId = document.querySelector('#seriesRegion').value;
      const metric = document.querySelector('#seriesMetric').value;
      const empty = document.querySelector('#seriesEmpty');
      if (!regionId) {
        empty.querySelector('b').textContent = 'Select a regional aggregate first';
        return;
      }
      const url = new URL(window.ClimateRisk.seriesUrl, window.location.origin);
      url.searchParams.set('region_id', regionId);
      url.searchParams.set('metric', metric);
      try {
        const result = await fetch(url, {headers:{Accept:'application/json'}}).then(response => response.ok ? response.json() : Promise.reject());
        const label = document.querySelector('#seriesMetric').selectedOptions[0].textContent;
        document.querySelector('#seriesTitle').textContent = label;
        if (!result.count) {
          empty.classList.remove('hidden');
          return;
        }
        empty.classList.add('hidden');
        chart?.destroy();
        chart = new Chart(document.querySelector('#seriesChart'), {
          type:'line',
          data:{labels:result.labels,datasets:[{label,data:result.values,borderColor:'#137d72',backgroundColor:'rgba(19,125,114,.12)',fill:true,tension:.25,pointRadius:2}]},
          options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{ticks:{maxTicksLimit:7}},y:{beginAtZero:false}}},
        });
      } catch {
        empty.querySelector('b').textContent = 'Could not load this series';
      }
    });
  }
})();
