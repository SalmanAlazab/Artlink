import http from 'k6/http';
import { check, group, sleep } from 'k6';
import { Trend } from 'k6/metrics';

/**
 * Artlink Laravel Mixed Load Test (Read + Search + Contact Click Tracking + Health)
 * Usage: k6 run --summary-trend-stats="avg,min,med,p(90),p(95),p(99),max" -e BASE_URL=http://localhost:8080 scripts/load-test.js
 */
const readTrend = new Trend('artlink_read_duration', true);
const searchTrend = new Trend('artlink_search_duration', true);
const clickTrend = new Trend('artlink_click_duration', true);

export const options = {
  stages: [
    { duration: '15s', target: 25 },
    { duration: '45s', target: 100 },
    { duration: '15s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<200', 'p(99)<400'],
    artlink_read_duration: ['p(95)<150', 'p(99)<300'],
    artlink_search_duration: ['p(95)<250', 'p(99)<500'],
    artlink_click_duration: ['p(95)<120', 'p(99)<250'],
  },
};

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8080';

export default function () {
  group('read_catalog_v1', () => {
    const sort = Math.random() > 0.5 ? 'featured' : 'latest';
    const artworksRes = http.get(
      `${BASE_URL}/api/v1/artworks?page=1&per_page=9999&category_id=1&sort=${sort}&lang=ar`,
    );
    readTrend.add(artworksRes.timings.duration);

    check(artworksRes, {
      'artworks 200': (r) => r.status === 200,
      'has ETag': (r) => Boolean(r.headers['Etag'] || r.headers['ETag']),
      'has X-Request-ID': (r) => Boolean(r.headers['X-Request-Id'] || r.headers['X-Request-ID']),
      'per_page clamped <= 24': (r) => {
        try {
          const body = JSON.parse(r.body);
          return body.meta && body.meta.per_page <= 24;
        } catch (_) {
          return false;
        }
      },
    });

    const catRes = http.get(`${BASE_URL}/api/v1/categories?lang=en`);
    readTrend.add(catRes.timings.duration);
    const etag = catRes.headers['Etag'] || catRes.headers['ETag'];
    if (etag) {
      const condRes = http.get(`${BASE_URL}/api/v1/categories?lang=en`, {
        headers: { 'If-None-Match': etag },
      });
      check(condRes, { 'categories conditional 304': (r) => r.status === 304 });
    }
  });

  if (Math.random() < 0.25) {
    group('search_catalog_v1', () => {
      const term = Math.random() > 0.5 ? 'coffee' : 'قافلة';
      const searchRes = http.get(
        `${BASE_URL}/api/v1/artworks?q=${encodeURIComponent(term)}&sort=featured&page=1&per_page=12&lang=ar`,
      );
      searchTrend.add(searchRes.timings.duration);
      check(searchRes, { 'search 200 or 429': (r) => r.status === 200 || r.status === 429 });
    });
  }

  if (Math.random() < 0.15) {
    group('contact_click_v1', () => {
      const payload = JSON.stringify({
        designer_id: 1,
        artwork_id: 1,
        channel_type: Math.random() > 0.5 ? 'whatsapp' : 'email',
        locale: 'ar',
      });
      const clickRes = http.post(`${BASE_URL}/api/v1/contact-clicks`, payload, {
        headers: { 'Content-Type': 'application/json' },
      });
      clickTrend.add(clickRes.timings.duration);
      check(clickRes, { 'click 202 or 429': (r) => r.status === 202 || r.status === 429 });
    });
  }

  sleep(0.2);
}
