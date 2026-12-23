import { readFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';

const password = 'BrowserFixturePassword2026!';
const product = 'Browser vegetables';
const nav = (page, name) => page.getByRole('navigation').getByRole('link', { name, exact: true });
const button = (target, name) => target.getByRole('button', { name, exact: true });
const field = (target, name) => target.getByLabel(name, { exact: true });
const dialog = (page) => page.getByRole('dialog');
const size = (page) => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function signIn(page, email) {
  await page.goto('/');
  await field(page, 'Email').fill(email);
  await field(page, 'Password').fill(password);
  await button(page, 'Sign in').click();
  await expect(page.getByRole('heading', { name: 'Donation overview' })).toBeVisible();
}

async function addPartner(page, organization, role) {
  await button(page, 'Add partner').click();
  await field(dialog(page), 'Organization name').fill(organization);
  await field(dialog(page), 'Role').selectOption(role);
  await button(dialog(page), 'Create partner').click();
  await expect(page.getByText(organization, { exact: true })).toBeVisible();
}

async function invite(coordinator, recipient, name, email, organization) {
  await button(coordinator, 'Invite member').click();
  const invitation = dialog(coordinator);
  await field(invitation, 'Email').fill(email);
  await field(invitation, 'Organization').selectOption({ label: organization });
  await button(invitation, 'Create invitation link').click();
  await expect(field(invitation, 'Invitation link')).toBeVisible();
  const link = await field(invitation, 'Invitation link').inputValue();
  await button(invitation, 'Close dialog').click();
  await recipient.goto(link);
  await expect(recipient.getByText(email, { exact: true })).toBeVisible();
  await field(recipient, 'Full name').fill(name);
  await field(recipient, 'Password').fill(password);
  await field(recipient, 'Confirm password').fill(password);
  await button(recipient, 'Create account').click();
  await expect(recipient.getByRole('heading', { name: 'Donation overview' })).toBeVisible();
}

async function openNotification(page, action) {
  await button(page, 'Notifications').click();
  await page.getByRole('button', { name: new RegExp(action + '.*' + product) }).click();
  const detail = dialog(page);
  await expect(detail.getByRole('heading', { name: product, exact: true })).toBeVisible();
  return detail;
}

async function openForm(target, name) {
  const summary = target.locator('summary').and(target.getByText(name, { exact: true }));
  await summary.click();
  return summary.locator('..').locator('form');
}

test('a new workspace can onboard partners and reconcile a donation', async ({ browser, page: coordinator, baseURL, ignoreHTTPSErrors }) => {
  const context = { baseURL, locale: 'en-US', ignoreHTTPSErrors };
  const donor = await browser.newPage(context);
  const receiver = await browser.newPage({ ...context, viewport: { width: 320, height: 780 } });
  const previousSession = await browser.newPage(context);
  const date = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Africa/Casablanca', dateStyle: 'short' })
    .format(Date.now() + 86_400_000);
  const bestBefore = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Africa/Casablanca', dateStyle: 'short' })
    .format(Date.now() + 8 * 86_400_000);
  const updatedBestBefore = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Africa/Casablanca', dateStyle: 'short' })
    .format(Date.now() + 9 * 86_400_000);

  try {
    await test.step('Recover from a missing page and see the workspace loading state', async () => {
      const missing = await coordinator.goto('/missing/workspace-page');
      expect(missing.status()).toBe(404);
      await expect(coordinator.getByRole('heading', { name: 'Page not found' })).toBeVisible();
      const workspace = /\/api\/workspace(?:\?.*)?$/;
      await coordinator.route(workspace, async (route) => {
        await expect(coordinator.getByRole('status', { name: '' }).filter({ hasText: 'Opening workspace' })).toBeVisible();
        await route.continue();
      }, { times: 1 });
      await coordinator.getByRole('link', { name: 'Back to workspace' }).click();
      await expect(coordinator.getByRole('heading', { name: 'Sign in to your workspace' })).toBeVisible();
      await coordinator.route(workspace, (route) => route.fulfill({ contentType: 'text/html', body: '<h1>Temporary outage</h1>' }), { times: 1 });
      await coordinator.reload();
      await expect(coordinator.getByRole('heading', { name: 'Workspace unavailable' })).toBeVisible();
      await button(coordinator, 'Try again').click();
      await expect(coordinator.getByRole('heading', { name: 'Sign in to your workspace' })).toBeVisible();
    });

    await test.step('Create partners and accept single-use invitations', async () => {
      await signIn(coordinator, 'coordinator@example.test');
      await expect(coordinator.getByRole('heading', { name: 'Needs attention' })).toBeVisible();
      await expect(coordinator.getByRole('heading', { name: 'Today’s pickups' })).toBeVisible();
      await button(coordinator, 'Refresh overview').click();
      await expect(coordinator.getByRole('status').filter({ hasText: 'Overview updated.' })).toHaveText('Overview updated.');
      await button(coordinator, 'View planner').click();
      await expect(coordinator).toHaveURL(/view=pickups&status=today/);
      await expect(button(coordinator, 'Today 0')).toHaveAttribute('aria-pressed', 'true');
      await nav(coordinator, 'Overview').click();
      await expect(coordinator.getByText('Fictional demo data', { exact: true })).toHaveCount(0);
      if (new URL(baseURL).protocol === 'https:') {
        const cookies = await coordinator.context().cookies();
        expect(cookies.find((cookie) => cookie.name === 'food_relay_session')).toMatchObject({
          secure: true, httpOnly: true, sameSite: 'Lax',
        });
      }
      await nav(coordinator, 'Team').click();
      await addPartner(coordinator, 'Browser Market', 'donor');
      await addPartner(coordinator, 'Browser Kitchen', 'receiver');
      const kitchen = coordinator.getByRole('listitem').filter({ hasText: 'Browser Kitchen' });
      const contact = await openForm(kitchen, 'Edit contact details');
      await field(contact, 'Site address').fill('Kitchen side entrance');
      await field(contact, 'Contact phone').fill('+212 612 345 678');
      await field(contact, 'Handoff instructions').fill('Ring the loading-bay bell.');
      await button(contact, 'Save contact details').click();
      await expect(kitchen.getByText('Kitchen side entrance', { exact: true })).toBeVisible();
      await invite(coordinator, donor, 'Browser Donor', 'donor@example.test', 'Browser Market · Donor');
      await invite(coordinator, receiver, 'Browser Receiver', 'receiver@example.test', 'Browser Kitchen · Receiving site');
      const menu = button(receiver, 'Workspace menu');
      await expect(menu).toHaveAttribute('aria-expanded', 'false');
      await menu.click();
      await expect(nav(receiver, 'Donations')).toBeVisible();
      await expect(nav(receiver, 'Team')).toHaveCount(0);
      await expect(nav(receiver, 'Handover')).toHaveCount(0);
      await receiver.keyboard.press('Escape');
      await expect(menu).toHaveAttribute('aria-expanded', 'false');
      await expect(menu).toBeFocused();
      expect(await size(receiver)).toBe(true);
    });

    await test.step('Change a password and invalidate an older session', async () => {
      await signIn(previousSession, 'receiver@example.test');
      await button(receiver, 'Workspace menu').click();
      await nav(receiver, 'Account').click();
      await expect(button(receiver, 'Workspace menu')).toHaveAttribute('aria-expanded', 'false');
      await field(receiver, 'Current password').fill(password);
      await field(receiver, 'New password').fill('BrowserChangedPassword2026!');
      await field(receiver, 'Confirm new password').fill('BrowserChangedPassword2026!');
      await button(receiver, 'Save password').click();
      await expect(receiver.getByText('Password updated.', { exact: true })).toBeVisible();
      await previousSession.reload();
      await expect(previousSession.getByRole('heading', { name: 'Sign in to your workspace' })).toBeVisible();
    });

    await test.step('Announce, schedule and collect the donation', async () => {
      await button(donor, 'New donation').click();
      const announce = dialog(donor);
      await field(announce, 'Product').fill(product);
      await field(announce, 'Offered quantity').fill('50');
      await field(announce, 'Pickup date').fill(date);
      await field(announce, 'Best-before date (optional)').fill(bestBefore);
      await field(announce, 'Pickup address').fill('Fictional pickup address');
      await button(announce, 'Announce donation').click();
      await expect(dialog(donor).getByRole('heading', { name: product, exact: true })).toBeVisible();
      const edit = await openForm(dialog(donor), 'Edit donation details');
      await field(edit, 'Pickup address').fill('Fictional pickup at the north gate');
      await button(edit, 'Save donation details').click();
      await expect(dialog(donor).getByText('Fictional pickup at the north gate', { exact: true })).toBeVisible();

      const detail = await openNotification(coordinator, 'Donation announced');
      await expect(detail.getByText('Updated Pickup address', { exact: true })).toBeVisible();
      const donationEdit = await openForm(detail, 'Edit donation details');
      const bestBeforeField = field(donationEdit, 'Best-before date (optional)');
      await expect(bestBeforeField).toHaveValue(bestBefore);
      await bestBeforeField.fill(updatedBestBefore);
      await button(donationEdit, 'Save donation details').click();
      await expect(detail.locator('.quantity-grid > div').filter({ hasText: 'Best-before date' }).locator('dd')).not.toBeEmpty();
      const schedule = await openForm(detail, 'Confirm pickup schedule');
      await field(schedule, 'Start time').fill('09:00');
      await field(schedule, 'End time').fill('10:30');
      await button(schedule, 'Save pickup schedule').click();
      await expect(detail.getByText('09:00–10:30', { exact: true })).toBeVisible();
      await button(detail, 'Close dialog').click();
      await nav(coordinator, 'Overview').click();
      await expect(coordinator.getByRole('heading', { name: 'Upcoming pickups (1)' })).toBeVisible();
      const street = coordinator.getByRole('region', { name: 'Donation totals' });
      await expect(button(street, '1 Awaiting collection')).toBeVisible();
      await button(street, 'Open ' + product).click();
      await expect(dialog(coordinator).getByRole('heading', { name: product, exact: true })).toBeVisible();
      await expect(dialog(coordinator).locator('.detail-steps [aria-current=step]')).toHaveText('Collected');
      await button(dialog(coordinator), 'Close dialog').click();
      await button(coordinator, 'View all upcoming').click();
      await expect(coordinator).toHaveURL(/view=pickups&status=upcoming/);
      await expect(coordinator.getByRole('article').filter({ hasText: product })).toBeVisible();
      await openNotification(coordinator, 'Donation announced');
      const scheduledDetail = dialog(coordinator);
      await button(scheduledDetail, 'Confirm collection').click();
      const correction = await openForm(scheduledDetail, 'Correct collection');
      await field(correction, 'Collected quantity').fill('48');
      await field(correction, 'Correction reason').fill('Two crates stayed with the donor.');
      await button(correction, 'Save correction').click();
      await expect(scheduledDetail.getByText('Changed from 50 crates to 48 crates.', { exact: true })).toBeVisible();
    });

    await test.step('Allocate, account for unallocated food and dispatch', async () => {
      const detail = dialog(coordinator);
      await field(detail, 'Receiving site').selectOption({ label: 'Browser Kitchen' });
      await field(detail, 'Allocation quantity').fill('43');
      await button(detail, 'Allocate delivery').click();
      await expect(detail.getByText('43 crates allocated', { exact: true })).toBeVisible();
      const unallocated = await openForm(detail, 'Account for unallocated food');
      await field(unallocated, 'Quantity').fill('5');
      await field(unallocated, 'Outcome').selectOption('returned');
      await field(unallocated, 'Outcome note').fill('Five crates returned before dispatch.');
      await button(unallocated, 'Save outcome').click();
      await expect(detail.getByText('Five crates returned before dispatch.', { exact: true })).toBeVisible();
      await button(detail, 'Close dialog').click();
      await expect(nav(coordinator, 'Dispatch')).toHaveAccessibleDescription('Deliveries to dispatch 1');
      await nav(coordinator, 'Dispatch').click();
      const delivery = coordinator.getByRole('article').filter({ hasText: product });
      await expect(delivery.getByText('Kitchen side entrance', { exact: true })).toBeVisible();
      await expect(delivery.getByRole('link', { name: '+212 612 345 678' })).toHaveAttribute('href', 'tel:+212612345678');
      const departure = await openForm(delivery, 'Confirm departure');
      await field(departure, 'Hours to confirm receipt').fill('3');
      await field(departure, 'Handoff note (optional)').fill('Use the side door.');
      await button(departure, 'Confirm departure').click();
      await expect(coordinator.getByText('No deliveries are ready to dispatch.', { exact: true })).toBeVisible();
      await expect(nav(coordinator, 'Dispatch')).toHaveAccessibleDescription('');
      await button(coordinator, 'Awaiting receipt 1').click();
      await expect(coordinator).toHaveURL(/view=dispatch&status=in_transit/);
      await expect(delivery.getByText('Receipt deadline', { exact: true })).toBeVisible();
      const followUp = await openForm(delivery, 'Log receipt follow-up');
      await field(followUp, 'Follow-up note').fill('Kitchen asked us to check again this afternoon.');
      await field(followUp, 'Check again in hours (optional)').fill('2');
      await button(followUp, 'Save follow-up').click();
      await expect(delivery.getByText('Kitchen asked us to check again this afternoon.', { exact: true })).toBeVisible();
      await expect(delivery.getByText('Next receipt check', { exact: true })).toBeVisible();
      await button(delivery, 'View donation').click();
      await expect(dialog(coordinator).getByText('Receipt follow-up logged', { exact: true })).toBeVisible();
      await button(dialog(coordinator), 'Close dialog').click();
      await button(coordinator, 'Follow-ups due 0').click();
      await expect(coordinator.getByText('No receipt follow-ups are due.', { exact: true })).toBeVisible();
      await button(coordinator, 'Overdue receipts 0').click();
      await expect(coordinator.getByText('No receipts are overdue.', { exact: true })).toBeVisible();
      await nav(coordinator, 'Handover').click();
      await button(coordinator, 'Awaiting receipt 1').click();
      await expect(coordinator).toHaveURL(/view=handover&status=waiting/);
      const task = coordinator.getByRole('button', { name: /Browser vegetables.*Browser Kitchen/ });
      await expect(task).toContainText('Kitchen asked us to check again this afternoon.');
      await task.click();
      await expect(dialog(coordinator).getByRole('heading', { name: product })).toBeVisible();
      await button(dialog(coordinator), 'Close dialog').click();
      await button(coordinator, 'Priority actions 0').click();
      await expect(button(coordinator, 'Print selection')).toBeDisabled();
    });

    await test.step('Record a receipt on mobile and correct the quantity', async () => {
      const detail = await openNotification(receiver, 'Departure confirmed');
      await expect(detail.getByText('Ring the loading-bay bell.', { exact: true })).toBeVisible();
      await expect(detail.getByText('Kitchen asked us to check again this afternoon.', { exact: true })).toHaveCount(0);
      const receipt = await openForm(detail, 'Record receipt');
      await field(receipt, 'Received quantity').fill('40');
      await field(receipt, 'Receipt note (optional)').fill('Counted forty at the side door.');
      await button(receipt, 'Confirm receipt').click();
      await expect(detail.getByText('3 crates to resolve', { exact: true })).toBeVisible();
      expect(await size(receiver)).toBe(true);
      await button(detail, 'Close dialog').click();

      const coordinatorDetail = await openNotification(coordinator, 'Receipt with a shortage');
      const correction = await openForm(coordinatorDetail, 'Correct receipt');
      await field(correction, 'Received quantity').fill('41');
      await field(correction, 'Correction reason').fill('One crate was counted separately at reception.');
      await button(correction, 'Save correction').click();
      await expect(coordinatorDetail.getByText('2 crates to resolve', { exact: true })).toBeVisible();
      await button(coordinatorDetail, 'Close dialog').click();
    });

    await test.step('Resolve both outcomes and verify the report and CSV', async () => {
      await nav(coordinator, 'Overview').click();
      await button(coordinator, 'Open discrepancies 1').click();
      await expect(coordinator).toHaveURL(/view=discrepancies/);
      const delivery = coordinator.getByRole('article').filter({ hasText: product });
      const resolution = await openForm(delivery, 'Resolve discrepancy');
      await field(resolution, 'Quantity to resolve').fill('1');
      await field(resolution, 'Outcome').selectOption('returned');
      await field(resolution, 'Resolution note').fill('One crate returned.');
      await button(resolution, 'Save resolution').click();
      await expect(delivery.getByText('1 crate to resolve', { exact: true })).toBeVisible();
      await field(resolution, 'Outcome').selectOption('damaged');
      await field(resolution, 'Resolution note').fill('One crate damaged.');
      await button(resolution, 'Save resolution').click();
      await expect(coordinator.getByText('No open delivery discrepancies.', { exact: true })).toBeVisible();

      const detail = await openNotification(receiver, 'Discrepancy resolved');
      await expect(detail.getByText('2 crates accounted for.', { exact: true })).toBeVisible();
      await expect(detail.getByText('One crate returned.', { exact: true })).toBeVisible();
      await expect(detail.getByText('One crate damaged.', { exact: true })).toBeVisible();
      await button(detail, 'Close dialog').click();
      await field(receiver, 'Language').selectOption('fr');
      await button(receiver, 'Menu de l’espace de travail').click();
      await expect(nav(receiver, 'Compte')).toBeVisible();
      await receiver.keyboard.press('Escape');
      expect(await size(receiver)).toBe(true);

      await nav(coordinator, 'Reports').click();
      await field(coordinator, 'From').fill(date);
      await field(coordinator, 'To').fill(date);
      await button(coordinator, 'Apply dates').click();
      await expect(coordinator.getByText('Unallocated food accounted for', { exact: true })).toBeVisible();
      const downloaded = coordinator.waitForEvent('download');
      await coordinator.getByRole('link', { name: 'Download CSV' }).click();
      const csv = await readFile(await (await downloaded).path(), 'utf8');
      expect(csv).toContain('Unallocated quantity accounted for');
      expect(csv).toMatch(/"Browser vegetables".*,crates,50,48,43,41,0,0,closed,0,5/);
    });

    await test.step('Keep the section and status filter when reopening the workspace', async () => {
      await nav(coordinator, 'Donations').click();
      await expect(coordinator.getByRole('button', { name: /Browser vegetables FR-/ })).toContainText('Best-before:');
      await field(coordinator, 'Filter by status').selectOption('closed');
      await expect(coordinator).toHaveURL(/view=donations&status=closed/);
      await coordinator.reload();
      await expect(field(coordinator, 'Filter by status')).toHaveValue('closed');
      let signalPageTwo;
      const pageTwoStarted = new Promise((resolve) => { signalPageTwo = resolve; });
      let releasePageTwo;
      const pageTwoGate = new Promise((resolve) => { releasePageTwo = resolve; });
      await coordinator.route(/\/api\/donations\?/, async (route) => {
        const url = new URL(route.request().url());
        if (url.searchParams.get('q') === 'browser veg' && url.searchParams.get('page') === '2') {
          signalPageTwo();
          await pageTwoGate;
        }
        const response = await route.fetch();
        const payload = await response.json();
        if (url.searchParams.get('q') === 'browser veg' && url.searchParams.get('page') === '1') {
          payload.pages = 2;
          payload.matched = 21;
        } else if (url.searchParams.get('q') === 'browser veg' && url.searchParams.get('page') === '2') {
          payload.page = 2;
          payload.pages = 2;
          payload.matched = 21;
          payload.donations = [];
        }
        await route.fulfill({ response, body: JSON.stringify(payload) });
      });
      const search = field(coordinator, 'Search donations');
      await search.fill('No such donation');
      await expect(coordinator.getByText('No donations match these filters.', { exact: true })).toBeVisible();
      await search.fill('browser veg');
      await expect(coordinator.getByRole('button', { name: /Browser vegetables FR-/ })).toBeVisible();
      await expect(button(coordinator, 'Next')).toBeEnabled();
      const donationList = coordinator.locator('section[aria-labelledby="donation-list-heading"]');
      const previous = button(coordinator, 'Previous');
      await button(coordinator, 'Next').click();
      await pageTwoStarted;
      await expect(donationList).toHaveAttribute('aria-busy', 'true');
      await expect(previous).toBeDisabled();
      await expect(button(coordinator, 'Next')).toBeDisabled();
      releasePageTwo();
      await expect(donationList).toHaveAttribute('aria-busy', 'false');
      await coordinator.unroute(/\/api\/donations\?/);
      await button(coordinator, 'Clear filters').click();
      await expect(search).toHaveValue('');
      await expect(search).toBeFocused();
      await expect(field(coordinator, 'Filter by status')).toHaveValue('');
      await expect(button(coordinator, 'Clear filters')).toHaveCount(0);
      await expect(nav(coordinator, 'Donations')).toHaveAttribute('aria-current', 'page');
      await coordinator.goBack();
      await expect(coordinator.getByRole('heading', { name: 'Reports', exact: true })).toBeVisible();

      await receiver.goto('/?view=team');
      await expect(receiver.getByRole('heading', { name: 'Vue d’ensemble des dons' })).toBeVisible();
      await button(receiver, 'Menu de l’espace de travail').click();
      await expect(nav(receiver, 'Équipe')).toHaveCount(0);
    });

    await test.step('Return to sign-in when a session expires during an edit', async () => {
      await nav(coordinator, 'Donations').click();
      await button(coordinator, 'New donation').click();
      const form = dialog(coordinator);
      await field(form, 'Donor').selectOption({ label: 'Browser Market' });
      await field(form, 'Product').fill('Unsaved fixture donation');
      await field(form, 'Offered quantity').fill('2');
      await field(form, 'Pickup date').fill(date);
      await field(form, 'Pickup address').fill('Fictional address');
      await coordinator.context().clearCookies();
      await button(form, 'Announce donation').click();
      await expect(coordinator.getByRole('heading', { name: 'Sign in to your workspace' })).toBeVisible();
      await expect(coordinator.getByText('Workspace access changed. Sign in again.', { exact: true })).toBeVisible();
      await field(coordinator, 'Email').fill('COORDINATOR@EXAMPLE.TEST');
      await field(coordinator, 'Password').fill(password);
      await button(coordinator, 'Sign in').click();
      await expect(coordinator.getByRole('heading', { name: 'Donations', exact: true })).toBeVisible();
      await field(coordinator, 'Filter by status').selectOption('');
      await expect(coordinator.getByText('Unsaved fixture donation', { exact: true })).toHaveCount(0);
    });
  } finally {
    await Promise.all([donor.close(), receiver.close(), previousSession.close()]);
  }
});
