/**
 * k6 Load Benchmark — Read/Write Split (`DB_READ_WRITE_SPLIT=true`, `sticky => true`)
 * FASE 64.2 (ADR-003): Verifica consistencia read-after-write y latencia p95 en primario + réplica.
 *
 * Uso:
 *   k6 run -e BASE_URL=https://staging.scisenselab.com \
 *          -e TEST_USER_EMAIL=admin@scisenselab.com \
 *          -e TEST_USER_PASSWORD=... \
 *          tests/Load/load-read-write-split.js
 */
import http from 'k6/http';
import { check, group, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';
import { BASE_URL, TEST_USER, getAuthHeaders } from './k6-config.js';
import { login, checkApiResponse } from './helpers.js';

const readLatency = new Trend('rw_split_read_duration');
const writeThenReadLatency = new Trend('rw_split_sticky_duration');
const stickyConsistencyRate = new Rate('rw_split_sticky_consistency');

export const options = {
  scenarios: {
    read_heavy_replicas: {
      executor: 'constant-vus',
      vus: 10,
      duration: '1m',
      exec: 'readHeavyFlow',
    },
    write_then_read_sticky: {
      executor: 'constant-vus',
      vus: 3,
      duration: '1m',
      exec: 'writeThenReadFlow',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    rw_split_read_duration: ['p(95)<300'],
    rw_split_sticky_duration: ['p(95)<500'],
    rw_split_sticky_consistency: ['rate==1.0'],
  },
};

export function setup() {
  const token = login(TEST_USER.email, TEST_USER.password);
  return { token };
}

export function readHeavyFlow(data) {
  const headers = getAuthHeaders(data.token);
  group('Read Replica Queries', () => {
    const resProductos = http.get(`${BASE_URL}/api/productos?per_page=20`, { headers });
    readLatency.add(resProductos.timings.duration);
    checkApiResponse(resProductos, 200, 'read productos');

    const resClientes = http.get(`${BASE_URL}/api/clientes?per_page=20`, { headers });
    readLatency.add(resClientes.timings.duration);
    checkApiResponse(resClientes, 200, 'read clientes');
  });
  sleep(0.5);
}

export function writeThenReadFlow(data) {
  const headers = getAuthHeaders(data.token);
  group('Sticky Write-Then-Read Consistency', () => {
    const uniqueSuffix = `${__VU}_${__ITER}_${Date.now()}`;
    const payload = JSON.stringify({
      nombre: `Etiqueta Sticky ${uniqueSuffix}`,
      color: '#10B981',
    });

    const createRes = http.post(`${BASE_URL}/api/etiquetas`, payload, { headers });
    writeThenReadLatency.add(createRes.timings.duration);

    if (createRes.status === 201) {
      const body = createRes.json();
      const createdId = body?.data?.id ?? body?.id;
      if (createdId) {
        const readRes = http.get(`${BASE_URL}/api/etiquetas/${createdId}`, { headers });
        const consistent = check(readRes, {
          'sticky read returns 200 immediately after write': (r) => r.status === 200,
        });
        stickyConsistencyRate.add(consistent ? 1 : 0);

        http.del(`${BASE_URL}/api/etiquetas/${createdId}`, null, { headers });
      } else {
        stickyConsistencyRate.add(0);
      }
    } else {
      stickyConsistencyRate.add(0);
    }
  });
  sleep(1);
}
