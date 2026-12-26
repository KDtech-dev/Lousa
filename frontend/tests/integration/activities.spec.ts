import { expect, test, type Page } from "@playwright/test";

const password = process.env.E2E_PASSWORD!;

async function login(page: Page, email: string) {
  await page.goto("/login");
  await page.getByLabel("E-mail", { exact: true }).fill(email);
  await page.getByLabel("Senha", { exact: true }).fill(password);
  await page.getByRole("button", { name: "Entrar", exact: true }).click();
}

test("painel inicial abre após o login sem exibir dados que o servidor não fornece", async ({
  page,
}) => {
  await login(page, "professora@example.com");
  await expect(page.getByRole("heading", { name: /Olá, Ana/ })).toBeVisible();
  await expect(page.getByRole("alert")).toHaveCount(0);

  const stats = page.getByLabel("Indicadores da plataforma");
  await expect(stats.getByText("Avaliações criadas")).toBeVisible();
  await expect(stats.getByText("Pendentes de correção")).toHaveCount(0);
  await expect(page.getByText("As correções estão em dia.")).toHaveCount(0);
  await expect(page.getByText(/materiais na sua biblioteca/)).toHaveCount(0);
});

test("professor entra, cria, edita e arquiva uma atividade no servidor", async ({
  page,
}) => {
  await login(page, "professora@example.com");
  await expect(page.locator(".sidebar")).toBeVisible();
  await page
    .locator(".sidebar")
    .getByRole("link", { name: "Avaliações", exact: true })
    .click();
  await page.getByRole("link", { name: "Nova avaliação" }).click();

  await page.getByLabel("Título *").fill("Estrutura celular");
  await page.getByLabel("Disciplina *").fill("Biologia");
  await page
    .getByRole("textbox", { name: /Enunciado/ })
    .fill("Qual organela produz energia?");
  const options = ["Mitocôndria", "Ribossomo", "Lisossomo", "Vacúolo"];
  for (const [index, option] of options.entries())
    await page
      .getByRole("textbox", { name: `Texto da alternativa ${index + 1} da questão 1` })
      .fill(option);
  await page
    .getByRole("radio", { name: "Alternativa 1 é a resposta correta da questão 1" })
    .check();
  await page.getByRole("button", { name: "Salvar avaliação" }).click();
  await expect(page).toHaveURL(/\/avaliacoes\/\d+$/);
  await expect(page.getByText("Atividade criada e salva.")).toBeVisible();

  await page.getByLabel("Título *").fill("Estrutura celular revisada");
  await page.getByRole("button", { name: "Salvar avaliação" }).click();
  await expect(page.getByText("Atividade salva.", { exact: true })).toBeVisible();

  // Reloading proves the edit came back from the server.
  await page.reload();
  await expect(page.getByLabel("Título *")).toHaveValue(
    "Estrutura celular revisada",
  );

  await page
    .locator(".sidebar")
    .getByRole("link", { name: "Avaliações", exact: true })
    .click();
  await page
    .getByRole("button", { name: "Arquivar Estrutura celular revisada" })
    .click();
  await page
    .getByRole("dialog")
    .getByRole("button", { name: "Arquivar avaliação" })
    .click();
  await expect(page.getByRole("dialog")).toHaveCount(0);
  await expect(page.getByText(/^Avaliação arquivada/)).toBeVisible();

  await page.reload();
  await expect(page.getByRole("button", { name: /Ativas 0/ })).toBeVisible();
  await page.getByRole("button", { name: /Arquivadas 1/ }).click();
  await expect(
    page.getByRole("heading", { name: "Estrutura celular revisada" }),
  ).toBeVisible();
});

test("conta de aluno não entra na área do professor", async ({ page }) => {
  await login(page, "aluno@example.com");
  await expect(page.getByRole("alert")).toContainText(
    "Esta conta não tem perfil de professor",
  );
  await expect(page.locator(".sidebar")).toHaveCount(0);
});

test("sair encerra a sessão no servidor", async ({ page }) => {
  await login(page, "professora@example.com");
  await expect(page.locator(".sidebar")).toBeVisible();
  const loggedOut = page.waitForResponse(
    (response) =>
      response.url().endsWith("/api/logout") &&
      response.request().method() === "POST",
  );
  await page.getByRole("button", { name: "Sair", exact: true }).click();
  expect((await loggedOut).status()).toBe(204);
  await page.goto("/avaliacoes");
  await expect(page).toHaveURL(/\/login$/);
});
