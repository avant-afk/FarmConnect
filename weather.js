(function () {
    'use strict';

    const locations = {
        'Nakuru': [-0.3031, 36.0800],
        'Nairobi': [-1.2921, 36.8219],
        'Mombasa': [-4.0435, 39.6682],
        'Kisumu': [-0.0917, 34.7680],
        'Uasin Gishu': [0.5143, 35.2698],
        'Kiambu': [-1.1714, 36.8356],
        'Meru': [0.0463, 37.6559],
        'Nyeri': [-0.4197, 36.9553],
        'Kakamega': [0.2827, 34.7519],
        'Kilifi': [-3.6305, 39.8499],
        'Machakos': [-1.5177, 37.2634],
        'Laikipia': [0.3606, 36.7819],
        'Kajiado': [-1.8524, 36.7768],
        'Trans Nzoia': [1.0157, 35.0062],
        'Bungoma': [0.5635, 34.5606],
        'Nandi': [0.1836, 35.1269],
        'Kericho': [-0.3676, 35.2831],
        'Murang’a': [-0.7210, 37.1526],
        'Embu': [-0.5312, 37.4506]
    };

    const descriptions = {
        0: 'Clear sky',
        1: 'Mostly clear',
        2: 'Partly cloudy',
        3: 'Overcast',
        45: 'Fog',
        48: 'Rime fog',
        51: 'Light drizzle',
        53: 'Drizzle',
        55: 'Heavy drizzle',
        56: 'Freezing drizzle',
        57: 'Heavy freezing drizzle',
        61: 'Light rain',
        63: 'Rain',
        65: 'Heavy rain',
        66: 'Freezing rain',
        67: 'Heavy freezing rain',
        71: 'Light snow',
        73: 'Snow',
        75: 'Heavy snow',
        77: 'Snow grains',
        80: 'Light showers',
        81: 'Rain showers',
        82: 'Heavy showers',
        85: 'Snow showers',
        86: 'Heavy snow showers',
        95: 'Thunderstorm',
        96: 'Thunderstorm with hail',
        99: 'Severe thunderstorm with hail'
    };

    function render(widget, forecast) {
        const current = forecast.current;
        const today = forecast.daily;
        const temperature = Math.round(current.temperature_2m);
        const high = Math.round(today.temperature_2m_max[0]);
        const low = Math.round(today.temperature_2m_min[0]);
        const rain = today.precipitation_probability_max[0];
        widget.querySelector('[data-weather-temperature]').textContent = temperature + '°C';
        widget.querySelector('[data-weather-description]').textContent = descriptions[current.weather_code] || 'Conditions updated';
        widget.querySelector('[data-weather-range]').textContent = low + '° / ' + high + '°C';
        widget.querySelector('[data-weather-rain]').textContent = 'Rain chance: ' + (rain === null ? '—' : rain + '%');
        widget.querySelector('[data-weather-wind]').textContent = Math.round(current.wind_speed_10m) + ' km/h';
        widget.querySelector('[data-weather-updated]').textContent = 'Updated ' + new Date(current.time).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        widget.querySelector('[data-weather-status]').hidden = true;
        widget.querySelector('[data-weather-stats]').hidden = false;
    }

    async function load(widget) {
        const select = widget.querySelector('[data-weather-county]');
        const county = select.value;
        const coordinates = locations[county];
        const status = widget.querySelector('[data-weather-status]');
        status.hidden = false;
        status.textContent = 'Loading the latest forecast for ' + select.options[select.selectedIndex].text + '…';
        widget.querySelector('[data-weather-stats]').hidden = true;

        if (!coordinates) {
            status.textContent = 'Choose a supported county to view its forecast.';
            return;
        }

        const params = new URLSearchParams({
            latitude: String(coordinates[0]),
            longitude: String(coordinates[1]),
            current: 'temperature_2m,weather_code,wind_speed_10m',
            daily: 'temperature_2m_max,temperature_2m_min,precipitation_probability_max',
            timezone: 'Africa/Nairobi',
            forecast_days: '1'
        });

        try {
            const response = await fetch('https://api.open-meteo.com/v1/forecast?' + params.toString());
            if (!response.ok) {
                throw new Error('Weather service returned ' + response.status);
            }
            const forecast = await response.json();
            if (!forecast.current || !forecast.daily) {
                throw new Error('Weather response was incomplete');
            }
            render(widget, forecast);
        } catch (error) {
            status.textContent = 'Weather is temporarily unavailable. Check your internet connection and try again.';
            console.error('FarmConnect weather request failed:', error);
        }
    }

    document.querySelectorAll('[data-weather-widget]').forEach(function (widget) {
        const select = widget.querySelector('[data-weather-county]');
        const initialCounty = widget.dataset.county;
        if (initialCounty && Array.from(select.options).some(function (option) { return option.value === initialCounty; })) {
            select.value = initialCounty;
        }
        select.addEventListener('change', function () { load(widget); });
        widget.querySelector('[data-weather-refresh]').addEventListener('click', function () { load(widget); });
        load(widget);
        window.setInterval(function () { load(widget); }, 30 * 60 * 1000);
    });
})();
