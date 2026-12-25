// Starts the real Laravel server on a throwaway SQLite database.
// Every setting that could point at a developer's database is overridden here.
import { spawn, spawnSync } from "node:child_process";
import { randomBytes } from "node:crypto";
import { mkdtempSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

const backend = fileURLToPath(new URL("../../../backend/", import.meta.url));
const php = process.env.LOUSA_PHP_BIN || "php";
const { E2E_BACKEND_PORT: port, E2E_FRONTEND_ORIGIN: origin } = process.env;
const workdir = mkdtempSync(join(tmpdir(), "lousa-e2e-"));
const database = join(workdir, "database.sqlite");
writeFileSync(database, "");

const env = {
  ...process.env,
  APP_ENV: "e2e",
  APP_KEY: `base64:${randomBytes(32).toString("base64")}`,
  APP_URL: `http://127.0.0.1:${port}`,
  // A cached config would ignore the values below, so look for it elsewhere.
  APP_CONFIG_CACHE: join(workdir, "config.php"),
  DB_CONNECTION: "sqlite",
  DB_DATABASE: database,
  DB_URL: "",
  SESSION_DRIVER: "database",
  SESSION_DOMAIN: "null",
  SESSION_SECURE_COOKIE: "false",
  CACHE_STORE: "database",
  FRONTEND_ORIGINS: origin,
  SANCTUM_STATEFUL_DOMAINS: new URL(origin).host,
};

function artisan(...args) {
  const result = spawnSync(php, ["artisan", ...args], {
    cwd: backend,
    env,
    stdio: "inherit",
  });
  if (result.status !== 0) {
    console.error(`php artisan ${args[0]} falhou.`, result.error ?? "");
    process.exit(1);
  }
}

artisan("migrate", "--force");
artisan("db:seed", "--class=BrowserTestSeeder", "--force");

const server = spawn(
  php,
  ["artisan", "serve", "--host=127.0.0.1", `--port=${port}`, "--no-reload"],
  { cwd: backend, env, stdio: "inherit" },
);
server.on("exit", (code) => process.exit(code ?? 1));
