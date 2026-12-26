import { defineConfig } from "@playwright/test";

// Runs the real frontend against the real Laravel backend. No route is mocked.
const frontendPort = 5190;
const backendPort = 8190;
const frontendOrigin = `http://127.0.0.1:${frontendPort}`;
// The CSRF cookie is only readable by the page when both servers share the host.
const backendOrigin = `http://127.0.0.1:${backendPort}`;
process.env.E2E_PASSWORD ??= "senha-somente-do-teste";

export default defineConfig({
  testDir: "./tests/integration",
  workers: 1,
  timeout: 40_000,
  expect: { timeout: 8_000 },
  use: {
    baseURL: frontendOrigin,
    headless: true,
    trace: "retain-on-failure",
    launchOptions: {
      executablePath: process.env.LOUSA_CHROMIUM_PATH || undefined,
    },
  },
  reporter: "list",
  projects: [{ name: "chromium", use: { browserName: "chromium" } }],
  webServer: [
    {
      command: "node tests/integration/start-backend.mjs",
      url: `${backendOrigin}/up`,
      reuseExistingServer: false,
      env: {
        E2E_BACKEND_PORT: String(backendPort),
        E2E_FRONTEND_ORIGIN: frontendOrigin,
        E2E_PASSWORD: process.env.E2E_PASSWORD,
      },
      timeout: 60_000,
    },
    {
      command: `npm run dev -- --host 127.0.0.1 --port ${frontendPort} --strictPort`,
      url: frontendOrigin,
      reuseExistingServer: false,
      env: {
        VITE_LOUSA_MODE: "api",
        VITE_LOUSA_TEST_TOOLS: "false",
        VITE_LOUSA_API_BASE_URL: backendOrigin,
        VITE_LOUSA_API_LOGIN_PATH: "/api/login",
        VITE_LOUSA_API_CURRENT_USER_PATH: "/api/user",
        VITE_LOUSA_API_LOGOUT_PATH: "/api/logout",
        VITE_LOUSA_API_ACTIVITIES_PATH: "/api/activities",
        VITE_LOUSA_API_CSRF_PATH: "/sanctum/csrf-cookie",
        VITE_LOUSA_API_DASHBOARD_PATH: "",
        VITE_LOUSA_API_MATERIALS_PATH: "",
      },
      timeout: 30_000,
    },
  ],
});
