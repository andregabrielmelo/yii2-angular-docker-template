// The Angular dev server is the browser's only origin: it passes /api to the API, so the app
// needs no CORS and the refresh cookie (SameSite=Strict, path /api/v1/auth) stays first-party.
// The API serves its routes under /api itself, so the path goes through unchanged. Inside
// Docker Compose, API_URL is the nginx service (compose.yaml); running `npm start` on the host,
// it defaults to the port Compose publishes.
const target = process.env['API_URL'] ?? 'http://localhost:8080';

export default {
  '/api': {
    target,
    changeOrigin: true,
    // X-Forwarded-For and friends, so the API's logs and rate limits see the browser's address.
    xfwd: true,
  },
};
