// Staff Portal Tickets: list, open, reply, internal note, assign, close (server on :8096)
const { chromium } = require('playwright');
const B = 'http://127.0.0.1:8096';
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
(async () => {
  await fetch(B + '/reset');
  const t1 = await (await fetch(B + '/make-ticket')).text();
  await (await fetch(B + '/make-ticket?u=11&s=Cannot%20log%20in&c=Membership%20Access&m=My%20password%20does%20not%20work')).text();
  const br = await chromium.launch();
  const p = await (await br.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto(`${B}/login?as=2&to=tickets`);
  await p.waitForSelector('#tkList .tk-item');
  ok((await p.textContent('nav a[aria-current="page"] .count')).trim() === '2', 'sidebar shows 2 open tickets');
  ok(await p.locator('#tkList .tk-item').count() === 2, 'two open tickets listed');
  await p.fill('#tkSearch', 'sarah'); ok(await p.locator('#tkList .tk-item').count() === 1, 'search by member name'); await p.fill('#tkSearch', '');
  await p.locator('#tkList .tk-item', { hasText: 'Sarah' }).click();
  await p.waitForSelector('#tkOpen:not([hidden])');
  ok((await p.textContent('#tkSubject')) === 'Charged twice this week' && (await p.textContent('#tkThread')).includes('charged twice'), 'ticket opens with the member message');
  ok((await p.getAttribute('#tkMember', 'href')).includes('lookup/?q=sarah.thompson'), 'member name links to Member Lookup');
  // internal note
  await p.fill('#tkText', 'Checked PAD, double debit on Friday.'); await p.click('#tkReply button[data-mode=note]');
  await p.waitForSelector('.tk-msg.note'); ok((await p.textContent('#tkStatus option:checked')) === 'Open', 'a note keeps the ticket open');
  // reply
  await p.fill('#tkText', 'Hi Sarah, we refunded the extra charge. Sorry about that!'); await p.click('#tkReply button[data-mode=reply]');
  await p.waitForFunction(() => /Sent to the member/.test(document.getElementById('tkMsg').textContent));
  ok((await p.inputValue('#tkStatus')) === 'waiting' && (await p.inputValue('#tkAssignee')) === '2', 'reply sets Waiting on member and assigns it to me');
  ok(await p.locator('#tkList .tk-item').count() === 1, 'it leaves the Open list');
  await p.screenshot({ path: __dirname + '/shots/tickets.png' });
  // assign to someone else, then filter Mine
  await p.click('#tkFilter .chip[data-status=""]');
  await p.selectOption('#tkAssignee', '3'); await p.waitForFunction(() => /Saved/.test(document.getElementById('tkMsg').textContent));
  await p.check('#tkMine'); ok(await p.locator('#tkList .tk-item').count() === 0, 'Assigned to me filter'); await p.uncheck('#tkMine');
  // close
  await p.selectOption('#tkStatus', 'closed'); await p.waitForTimeout(400);
  await p.click('#tkFilter .chip[data-status=closed]'); ok(await p.locator('#tkList .tk-item').count() === 1, 'closed ticket under Closed');
  // deep link + member lookup shows the ticket
  await p.goto(`${B}/staff/tickets/?t=${t1}`); await p.waitForSelector('#tkOpen:not([hidden])');
  ok((await p.textContent('#tkSubject')) === 'Charged twice this week' && await p.locator('.tk-msg').count() === 3, 'link opens the ticket with all 3 messages');
  const lk = await p.evaluate(async () => { const f = new FormData(); f.append('action', 'nab_staff'); f.append('do', 'member_tickets'); f.append('nonce', NABSTAFF.nonce); f.append('id', 10); return (await (await fetch(NABSTAFF.ajax, { method: 'POST', body: f })).json()).data; });
  ok(lk.tickets.length === 1 && lk.tickets[0].status === 'Closed', 'Member Lookup lists the member ticket');
  // mobile
  const m = await (await br.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await m.goto(`${B}/login?as=2&to=tickets`); await m.waitForSelector('#tkList');
  ok(await m.evaluate(() => document.documentElement.scrollWidth) <= 392, 'no sideways scroll on a phone');
  ok(!errs.length, 'no page errors ' + JSON.stringify(errs));
  await br.close();
  console.log(fails ? fails + ' FAILED' : 'ALL PASSED');
  process.exit(fails ? 1 : 0);
})();
