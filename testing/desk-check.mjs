// Works the research panel in a real browser page (Playwright) and fails when something is wrong.
//   await checkDesk(page, { draft: true, shot: "panel.png" })   -> text of the message after saving, and the link
import assert from "node:assert/strict";

// Saves a draft from an answer that holds template code ("[template]" in the fake API).
export async function saveTemplateDraft(page, { root = ".automatio-desk", save = "Save as draft", open = "Open the draft" } = {}) {
  const desk = page.locator(root).first();
  await desk.getByRole("button", { name: "New question" }).click();
  await desk.locator(".automatio-desk__kind").nth(1).click();
  await desk.locator("textarea").fill("Heat pumps [template]");
  await desk.getByRole("button", { name: "Start" }).click();
  await desk.locator(".automatio-desk__body h2").first().waitFor({ timeout: 40_000 });
  await desk.getByRole("button", { name: save }).click();
  const link = desk.getByRole("link", { name: open });
  await link.waitFor({ timeout: 20_000 });
  return { message: await desk.locator(".automatio-desk__state").innerText(), url: await link.evaluate((a) => a.href) };
}

export async function checkDesk(page, { draft = true, shot, root = ".automatio-desk", save = "Save as draft", open = "Open the draft" } = {}) {
  const desk = page.locator(root).first();
  const ask = async (text) => {
    await desk.locator(".automatio-desk__kind").nth(1).click();
    await desk.locator("textarea").fill(text);
    await desk.getByRole("button", { name: "Start" }).click();
    await desk.locator(".automatio-desk__body h2").first().waitFor({ timeout: 40_000 });
  };
  await ask("Heat pumps [hostile]");
  assert.match(await desk.locator(".automatio-desk__body").innerText(), /moves heat instead of making it/);
  assert.equal(await page.evaluate(() => window.automatioInjected), undefined, "HTML from an answer was run");
  assert.equal(await desk.locator(".automatio-desk__body img, .automatio-desk__body script").count(), 0);
  await desk.getByRole("button", { name: "New question" }).click();
  await ask("Write about heat pumps for home owners.");
  if (shot) await page.screenshot({ path: shot, fullPage: true });

  let saved = null;
  if (draft) {
    await desk.getByRole("button", { name: save }).click();
    const link = desk.getByRole("link", { name: open });
    await link.waitFor({ timeout: 20_000 });
    saved = { message: await desk.locator(".automatio-desk__state").innerText(), url: await link.evaluate((a) => a.href) };
  }

  await desk.getByRole("button", { name: "New question" }).click();
  await desk.locator(".automatio-desk__kind").nth(3).click();
  await desk.locator("textarea").fill("https://example.com");
  await desk.getByRole("button", { name: "Start" }).click();
  await desk.getByText("This page is for examples.").waitFor({ timeout: 20_000 });
  return saved;
}
