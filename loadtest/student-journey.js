// k6 load test: students browsing, learning, chatting.
//   php artisan taalim:loadtest-seed --users=1000      (on a staging copy, never production data)
//   k6 run -e BASE_URL=https://staging.example loadtest/student-journey.js
// Target (spec): 1,000 concurrent users for 30 minutes, p95 < 500 ms, errors < 1 %.
import http from 'k6/http'
import { check, group, sleep } from 'k6'
import { SharedArray } from 'k6/data'
import { uuidv4 } from 'https://jslib.k6.io/k6-utils/1.4.0/index.js'

const data = JSON.parse(open('./tokens.json'))
const users = new SharedArray('users', () => data.users)
const BASE = (__ENV.BASE_URL || 'http://localhost:8100').replace(/\/$/, '') + '/api/v1'
const VUS = Number(__ENV.VUS || 1000)
const HOLD = __ENV.HOLD || '30m'

export const options = {
  scenarios: {
    students: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '5m', target: VUS },
        { duration: HOLD, target: VUS },
        { duration: '2m', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
  },
  thresholds: {
    http_req_duration: ['p(95)<500'],
    http_req_failed: ['rate<0.01'],
    'http_req_duration{name:lesson}': ['p(95)<500'],
    'http_req_duration{name:send_message}': ['p(95)<500'],
  },
  summaryTrendStats: ['avg', 'p(90)', 'p(95)', 'p(99)', 'max'],
}

const pick = (arr) => arr[Math.floor(Math.random() * arr.length)]

export default function () {
  const user = users[(__VU - 1) % users.length]
  const params = (name) => ({ headers: { Authorization: `Bearer ${user.token}`, Accept: 'application/json', 'Accept-Language': user.locale, 'Content-Type': 'application/json' }, tags: { name } })

  group('open the app', () => {
    check(http.get(`${BASE}/app-config`, params('app_config')), { 'app-config 200': (r) => r.status === 200 })
    check(http.get(`${BASE}/home`, params('home')), { 'home 200': (r) => r.status === 200 })
    http.get(`${BASE}/me/badges`, params('badges'))
  })
  sleep(1 + Math.random() * 2)

  group('catalog', () => {
    check(http.get(`${BASE}/catalog/courses`, params('catalog')), { 'catalog 200': (r) => r.status === 200 })
    http.get(`${BASE}/catalog/courses/${data.course_slug}`, params('course'))
  })
  sleep(1 + Math.random() * 3)

  group('learn', () => {
    check(http.get(`${BASE}/courses/${data.course_slug}/outline`, params('outline')), { 'outline 200': (r) => r.status === 200 })
    const lesson = pick(data.lessons)
    check(http.get(`${BASE}/lessons/${lesson}`, params('lesson')), { 'lesson 200': (r) => r.status === 200 })
    // Video position saved every 15 s while watching: a few saves per visit.
    for (let i = 0; i < 3; i++) {
      sleep(5 + Math.random() * 10)
      check(http.put(`${BASE}/lessons/${lesson}/progress`, JSON.stringify({ position_seconds: 15 * (i + 1) }), params('progress')), { 'progress 200': (r) => r.status === 200 })
    }
    if (Math.random() < 0.3) http.put(`${BASE}/lessons/${lesson}/progress`, JSON.stringify({ completed: true }), params('progress'))
  })

  group('chat', () => {
    http.get(`${BASE}/conversations`, params('conversations'))
    check(http.get(`${BASE}/conversations/${data.conversation}/messages`, params('messages')), { 'messages 200': (r) => r.status === 200 })
    if (Math.random() < 0.1) {
      check(http.post(`${BASE}/conversations/${data.conversation}/messages`, JSON.stringify({ client_uuid: uuidv4(), body: 'Load test message' }), params('send_message')), {
        'sent 201': (r) => r.status === 201,
      })
    }
  })

  group('live', () => {
    http.get(`${BASE}/live-classes`, params('live'))
  })
  sleep(5 + Math.random() * 10)
}
