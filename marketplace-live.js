(function () {
    'use strict';

    const root = document.querySelector('[data-live-marketplace]');
    if (!root) {
        return;
    }

    const cards = root.querySelector('[data-marketplace-listings]');
    const prices = root.querySelector('[data-marketplace-prices]');
    const status = root.querySelector('[data-marketplace-status]');
    const csrf = root.dataset.csrf;
    const role = root.dataset.role;

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function makeListing(listing, token) {
        const article = element('article', 'listing-card');
        const imageWrap = element('div', 'listing-image-wrap');
        const image = element('img', 'listing-image');
        image.src = listing.image;
        image.alt = listing.produce_name;
        image.loading = 'lazy';
        const badge = element('span', 'listing-badge', listing.category);
        imageWrap.append(image, badge);

        const details = element('div', 'listing-details');
        details.append(
            element('h3', '', listing.produce_name),
            element('p', 'listing-meta', listing.county + ' · ' + Number(listing.quantity).toLocaleString() + ' ' + listing.unit + ' available')
        );
        if (listing.expiry_date) {
            details.append(element('p', 'listing-meta', 'Best before ' + listing.expiry_date));
        }
        const price = element('p', 'listing-price', 'KES ' + Number(listing.price_per_unit).toFixed(2) + ' ');
        price.append(element('span', '', '/ ' + listing.unit));
        details.append(price, element('p', 'listing-farmer', 'Listed by ' + listing.farmer_name));
        details.append(element(
            'p',
            'listing-rating',
            listing.farmer_review_count > 0
                ? '★ ' + Number(listing.farmer_rating).toFixed(1) + ' (' + listing.farmer_review_count + ' reviews)'
                : 'New seller'
        ));

        if (role === 'buyer') {
            const form = element('form', 'listing-order');
            form.method = 'POST';
            form.action = 'dashboard.php';
            const fields = [
                ['csrf_token', token],
                ['action', 'place_order'],
                ['listing_id', String(listing.listing_id)]
            ];
            fields.forEach(function (field) {
                const hidden = element('input');
                hidden.type = 'hidden';
                hidden.name = field[0];
                hidden.value = field[1];
                form.append(hidden);
            });
            const label = element('label', '', 'Quantity to request (' + listing.unit + ')');
            label.htmlFor = 'live-order-' + listing.listing_id;
            const input = element('input');
            input.id = label.htmlFor;
            input.name = 'quantity';
            input.type = 'number';
            input.min = '0.01';
            input.max = String(listing.quantity);
            input.step = '0.01';
            input.required = true;
            const field = element('div', 'form-field');
            field.append(label, input);
            form.append(field);
            const button = element('button', 'button button-primary', 'Request this produce');
            button.type = 'submit';
            form.append(button);
            details.append(form);
        } else if (role === '') {
            const link = element('a', 'button button-outline listing-order', 'Register as a buyer to request');
            link.href = 'buyer-register.php';
            details.append(link);
        }

        article.append(imageWrap, details);
        return article;
    }

    function renderPrices(rows) {
        if (!prices) {
            return;
        }
        const body = prices.querySelector('tbody');
        if (!body) {
            return;
        }
        const empty = root.querySelector('[data-price-empty]');
        if (empty) {
            empty.hidden = rows.length > 0;
        }
        body.replaceChildren();
        rows.forEach(function (price) {
            const row = element('tr');
            [
                price.produce_name,
                price.market_name || 'Local market',
                price.county,
                'KES ' + Number(price.price_per_unit).toFixed(2) + ' / ' + price.unit,
                price.recorded_on
            ].forEach(function (value) {
                row.append(element('td', '', String(value)));
            });
            body.append(row);
        });
    }

    async function refresh(force) {
        if (document.hidden && !force) {
            return;
        }
        try {
            const query = new URLSearchParams({ q: root.dataset.search || '', county: root.dataset.county || '' });
            const response = await fetch('marketplace-api.php?' + query.toString(), { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error('Marketplace refresh failed: ' + response.status);
            }
            const data = await response.json();
            if (data.csrf_token) {
                root.dataset.csrf = data.csrf_token;
            }

            if (cards) {
                cards.replaceChildren();
                data.listings.forEach(function (listing) {
                    cards.append(makeListing(listing, data.csrf_token || csrf));
                });
            }
            const empty = root.querySelector('[data-marketplace-empty]');
            if (empty) {
                empty.hidden = data.listings.length > 0;
            }
            const count = root.querySelector('[data-marketplace-count]');
            if (count) {
                count.textContent = data.listings.length + ' listing' + (data.listings.length === 1 ? '' : 's') + ' found';
            }
            renderPrices(data.prices);
            const lastUpdated = new Date(data.updated_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            if (status) {
                status.textContent = 'Marketplace refreshed at ' + lastUpdated;
            }
        } catch (error) {
            if (status) {
                status.textContent = 'Could not refresh the marketplace. Showing the latest page data.';
            }
            console.error('FarmConnect marketplace refresh failed:', error);
        }
    }

    refresh(true);
    window.setInterval(function () { refresh(false); }, 30000);
})();
