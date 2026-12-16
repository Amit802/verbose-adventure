// End to end check of the Staff Portal: node flow.js (server on :8096)
const { chromium } = require('playwright');
const B = 'http://127.0.0.1:8096', F = __dirname + '/fixtures/';
let fails = 0; const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fails++; };
(async () => {
  await fetch(B + '/reset');
  const br = await chromium.launch();
  const as = async (id, to = '') => { const p = await (await br.newContext()).newPage(); p.errs = []; p.on('pageerror', e => p.errs.push(e.message)); p.on('dialog', d => d.accept()); await p.goto(`${B}/login?as=${id}&to=${to}`); return p; };

  // Manager: documents
  let m = await as(3, 'documents');
  ok(await m.locator('#docEmpty').isVisible(), 'empty documents note');
  ok((await m.textContent('.drop span')).includes('up to 2 MB each'), 'upload box shows the server limit');
  // Several files at once, plus one too big for the server: the others still upload.
  const big = { name: 'huge-scan.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(3 * 1024 * 1024, 65) };
  const fx = (n, t) => ({ name: n, mimeType: t, buffer: require('fs').readFileSync(F + n) });
  await m.setInputFiles('#docFile', [fx('policy.txt', 'text/plain'), fx('billing.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'), big, fx('faq.pdf', 'application/pdf')]);
  // Picking the files starts the upload straight away (no Upload click).
  ok(await m.locator('#upList .up-item').count() === 4 && (await m.textContent('#upList .up-item.bad .up-st')) === 'Too big', 'chosen files listed, big one flagged');
  await m.waitForFunction(() => / of 4 uploaded/.test(document.getElementById('docMsg').textContent) && !document.getElementById('docSave').disabled, null, { timeout: 15000 }).catch(() => {});
  const upMsg = await m.textContent('#docMsg');
  const states = await m.$$eval('#upList .up-st', a => a.map(x => x.textContent));
  ok(upMsg.startsWith('3 of 4 uploaded') && JSON.stringify(states) === JSON.stringify(['Uploaded', 'Uploaded', 'Not uploaded', 'Uploaded']).replace('Not uploaded', 'Too big'), 'each file shows its result (' + states.join(', ') + ' | ' + upMsg.slice(0, 80) + ')');
  await m.screenshot({ path: __dirname + '/shots/upload-progress.png' });
  ok(await m.locator('#docTable tr.is-new').count() === 3 && m.url().includes('documents'), 'new documents added to the list at once, no page refresh');
  await m.locator('#docTable tr.is-new[data-title*="polic"] [data-act=view]').click(); await m.waitForTimeout(300);
  ok((await m.inputValue('#dmText')).length > 10, 'a just-added row works (View text)'); await m.click('#dmClose');
  ok(await m.locator('#docTable tbody tr').count() === 3, 'three documents uploaded');
  await m.click('#docPasteBtn'); await m.fill('#docTitle', 'Reply template'); await m.fill('#docPasteBox textarea', 'Sign off with Kind regards, NAB Solutions Customer Care.'); await m.click('#docSave'); await m.waitForTimeout(600); await m.reload();
  ok(await m.locator('#docTable tbody tr').count() === 4, 'pasted text document added');
  const row = t => m.locator(`#docTable tr[data-title*="${t}"]`);
  await row('billing').locator('[data-act=view]').click(); await m.waitForTimeout(400);
  ok((await m.inputValue('#dmText')).includes('PAD payments come out every Friday'), 'docx text extracted');
  await m.click('#dmClose');
  await row('faq').locator('[data-act=view]').click(); await m.waitForTimeout(400);
  ok((await m.inputValue('#dmText')).includes('20+ lenders'), 'pdf text extracted');
  await m.click('#dmClose');
  await row('faq').locator('[data-act=edit]').click(); await m.waitForTimeout(400);
  await m.fill('#dmText', 'Lending Finder FAQ. We work with more than 20 lenders.'); await Promise.all([m.waitForNavigation(), m.click('#dmSave')]);
  await row('faq').locator('[data-act=view]').click(); await m.waitForTimeout(400);
  ok((await m.inputValue('#dmText')).includes('more than 20 lenders'), 'edited text saved'); await m.click('#dmClose');
  await row('billing').locator('[data-act=toggle]').click(); await m.waitForTimeout(400); await m.reload();
  ok(await row('billing').locator('button.switch.off').count() === 1, 'toggle off persists');
  await row('reply').locator('[data-act=delete]').click(); await m.waitForTimeout(500); await m.reload();
  ok(await m.locator('#docTable tbody tr').count() === 3, 'document deleted');
  await m.fill('#docSearch', 'polic'); ok(await m.locator('#docTable tbody tr:visible').count() === 1, 'document search');
  const dl = await m.request.get(B + (await row('polic').locator('a.linkbtn').getAttribute('href')).replace(/&amp;/g,'&'));
  ok(dl.status() === 200 && (await dl.text()).includes('30 days'), 'download works for manager');
  await m.screenshot({ path: __dirname + '/shots/documents.png', fullPage: true });
  ok(!m.errs.length, 'no JS errors on documents ' + m.errs.join(';'));

  // Staff: documents read only, cannot call manage tasks
  let s = await as(2, 'documents');
  ok(await s.locator('#docUpload').count() === 0 && await s.locator('[data-act=delete]').count() === 0, 'staff sees no upload or delete');
  const nonce = await s.evaluate(() => NABSTAFF.nonce);
  const r = await s.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_staff', do: 'doc_delete', nonce, id: '101' } });
  ok((await r.json()).success === false, 'staff blocked from doc_delete');
  await m.reload(); ok(await m.locator('#docTable tbody tr').count() === 3, 'document still there');

  // Staff: reply assistant
  await s.goto(B + '/staff/reply');
  await s.fill('#memberEmail', 'sarah.thompson@example.com'); await s.waitForTimeout(1200);
  ok((await s.textContent('#memberCard')).includes('NAB-1364'), 'member card shows on email');
  await s.fill('#custMsg', 'Hi, I want to cancel. My card is 4111 1111 1111 1111 and SIN 123-456-789. Can I get a refund for this week? Call me at 403 555 0148.');
  await s.click('#suggest'); await s.waitForSelector('#rOut:not([hidden])', { timeout: 8000 });
  const reply = await s.inputValue('#replyText');
  ok(reply.includes('Hi Sarah') && !reply.includes('—') && !/\p{Extended_Pictographic}/u.test(reply), 'reply shown without em dash or emoji');
  ok((await s.textContent('#rTags')).includes('Cancellation'), 'tags shown');
  ok((await s.textContent('#rSources')).includes('Policy'), 'sources listed');
  const calls = (await (await fetch(B + '/plug/../state')).text().catch(()=>''));
  await s.click('#tones [data-tone=short]'); await s.waitForTimeout(800);
  ok((await s.inputValue('#replyText')).startsWith('[rewritten short]'), 'tone change rewrites');
  await s.screenshot({ path: __dirname + '/shots/reply.png', fullPage: true });
  ok(!s.errs.length, 'no JS errors on reply ' + s.errs.join(';'));

  // Staff: member lookup
  await s.goto(B + '/staff/lookup');
  await s.fill('#lookupQ', 'sam'); await s.click('#lookupForm button'); await s.waitForTimeout(700);
  ok(await s.locator('#lkResults li').count() === 2, 'two results for sam');
  await s.fill('#lookupQ', 'NAB-1364'); await s.click('#lookupForm button'); await s.waitForTimeout(1200);
  ok(await s.locator('#lkProfile').isVisible() && (await s.textContent('#pName')).includes('Sarah Thompson'), 'single result opens profile');
  ok((await s.textContent('#pDisputes')).includes('Equifax'), 'disputes listed');
  ok((await s.textContent('#pCollections')).includes('Metcredit'), 'collections listed');
  ok((await s.textContent('#pTickets')).includes('No tickets yet'), 'no tickets yet in lookup');
  ok(await s.locator('#pAccessLink').isHidden(), 'staff gets no Member Access link');
  await s.click('#pResend'); await s.waitForTimeout(600);
  ok(await s.locator('#pMsg').isVisible(), 'resend confirmation shown');
  await s.click('#pResend'); await s.waitForTimeout(600);
  ok((await s.textContent('#pMsg') + await s.textContent('#lkErr')).toLowerCase().includes('minute'), 'resend limited');
  await s.fill('#lookupQ', 'jessica'); await s.click('#lookupForm button'); await s.waitForTimeout(600);
  ok(await s.locator('#lkResults li').count() === 0, 'staff accounts are not searchable');
  await s.goto(B + '/staff/lookup?q=NAB-1364'); await s.waitForTimeout(1200);
  ok(await s.locator('#lkProfile').isVisible(), 'lookup from ?q');
  await s.screenshot({ path: __dirname + '/shots/lookup.png', fullPage: true });
  ok(!s.errs.length, 'no JS errors on lookup ' + s.errs.join(';'));

  // Discussions
  await s.goto(B + '/staff/discussions');
  ok(await s.locator('#topicsEmpty').isVisible(), 'empty topics note');
  await s.click('#newTopic'); await s.fill('#newTopicBox [name=title]', 'Saved replies for refund questions'); await s.selectOption('#newTopicBox [name=type]', 'process'); await s.fill('#newTopicBox [name=body]', 'We get the same refund question a lot.');
  await s.click('#newTopicBox [type=submit]'); await s.waitForTimeout(700);
  ok(await s.locator('#topics .topic').count() === 1, 'topic created');
  m = await as(3, 'discussions');
  const t = m.locator('#topics .topic').first();
  await t.locator('.vote, [data-act=vote]').first().click(); await m.waitForTimeout(500);
  await m.reload();
  ok((await m.locator('#topics .topic').first().textContent()).includes('2'), 'vote counted');
  const tp = m.locator('#topics .topic').first();
  await tp.locator('.topic-meta button.linkbtn').first().click();
  await tp.locator('.comments input').fill('Good idea, I will add one to Documents.');
  await tp.locator('.comments button[type=submit]').click(); await m.waitForTimeout(600);
  await m.reload();
  const tt = await m.locator('#topics .topic').first().textContent();
  ok(tt.includes('Good idea'), 'comment saved');
  ok(/discussing/i.test(tt), 'status moved to discussing');
  await m.locator('#topics .topic').first().locator('select').selectOption('planned').catch(() => {}); await m.waitForTimeout(500); await m.reload();
  ok(/planned/i.test(await m.locator('#topics .topic').first().textContent()), 'manager sets status');
  await m.screenshot({ path: __dirname + '/shots/discussions.png', fullPage: true });
  ok(!m.errs.length, 'no JS errors on discussions ' + m.errs.join(';'));

  // Home
  await m.goto(B + '/staff/'); const home = await m.textContent('main, .main, body');
  ok(home.includes('Saved replies') && home.includes('Policy'), 'home shows real topics and docs');
  await m.screenshot({ path: __dirname + '/shots/home.png', fullPage: true });

  // People: manager adds, changes role, resends, removes
  await m.goto(B + '/staff/team');
  ok(await m.locator('#teamTable tbody tr').count() === 3, 'team lists admin, staff, manager');
  ok((await m.locator('#teamTable').textContent()).includes('Mark Taylor (you)'), 'own row marked');
  const add = async (first, email, role) => { await m.fill('#teamAdd [name=first]', first); await m.fill('#teamAdd [name=last]', 'Test'); await m.fill('#teamAdd [name=email]', email); await m.selectOption('#teamAdd [name=role]', role); await m.click('#teamAdd [type=submit]'); await m.waitForTimeout(600); return m.textContent('#teamMsg'); };
  ok((await add('Priya', 'priya@nab.ca', 'nab_staff')).includes('has been added'), 'person added');
  ok(await m.locator('#teamTable tbody tr').count() === 4, 'new person in list');
  ok((await add('Sarah', 'sarah.thompson@example.com', 'nab_staff')).includes('member account'), 'member email refused');
  ok((await add('Jess', 'jessica@nab.ca', 'nab_staff')).includes('already on the team'), 'duplicate refused');
  const state = () => JSON.parse(require('fs').readFileSync(__dirname + '/state.json', 'utf8'));
  let S1 = state(); const pid = Object.keys(S1.users).find(k => S1.users[k].user_email === 'priya@nab.ca');
  ok(S1.mail.some(x => x[0] === 'priya@nab.ca' && x[1].includes('Staff Portal')), 'staff invite email sent');
  ok(S1.meta[pid] && S1.meta[pid].nab_welcome_sent == 1, 'member welcome email blocked for staff');
  const prow = m.locator(`#teamTable tr[data-id="${pid}"]`);
  await prow.locator('select').selectOption('nab_staff_manager'); await m.waitForTimeout(500);
  ok(state().users[pid].roles[0] === 'nab_staff_manager', 'role changed');
  await prow.locator('button:has-text("Resend")').click(); await m.waitForTimeout(500);
  ok((await m.textContent('#teamMsg')).includes('wait 10 minutes'), 'resend limited');
  await m.locator(`#teamTable tr[data-id="${pid}"] button:has-text("Remove")`).click(); await m.waitForTimeout(500);
  ok(await m.locator('#teamTable tbody tr').count() === 3 && state().users[pid].roles.length === 0, 'person removed');
  ok((await add('Priya', 'priya@nab.ca', 'nab_staff')).includes('has been added') && state().users[pid].roles[0] === 'nab_staff', 'removed person can be added back');
  await m.locator('#teamTable tbody tr').first().screenshot().catch(()=>{});
  await m.screenshot({ path: __dirname + '/shots/team.png', fullPage: true });
  ok(!m.errs.length, 'no JS errors on people ' + m.errs.join(';'));
  const sn = await s.evaluate(() => NABSTAFF.nonce);
  const sr = await s.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_staff', do: 'team_add', nonce: sn, first: 'X', email: 'x@nab.ca', role: 'nab_staff_manager' } });
  ok((await sr.json()).success === false, 'staff cannot add people');
  await s.goto(B + '/staff/team'); ok(!(await s.content()).includes('id="teamAdd"'), 'staff cannot open People');
  const ar = await m.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_staff', do: 'team_remove', nonce: await m.evaluate(() => NABSTAFF.nonce), id: '1' } });
  ok((await ar.json()).success === false, 'admin cannot be removed');

  // Logo from Customize > Site Identity
  const setOpt = (k, v) => { const f = __dirname + '/state.json', st = JSON.parse(require('fs').readFileSync(f, 'utf8')); st.opt = st.opt || {}; st.opt[k] = v; require('fs').writeFileSync(f, JSON.stringify(st)); };
  await m.goto(B + '/staff/'); ok(await m.locator('.brand-mark').textContent() === 'NAB', 'no logo set: NAB mark');
  setOpt('site_icon_url', '/fx/logo.svg'); await m.reload(); ok(await m.locator('.brand-mark img').count() === 1, 'site icon used when no logo');
  setOpt('theme_custom_logo', 55); await m.reload();
  ok(await m.locator('.logo-chip img').evaluate(i => i.complete && i.naturalWidth > 0), 'customizer logo shown');
  await m.screenshot({ path: __dirname + '/shots/logo.png' });

  // ACF "Staff Portal logo" on the Dashboard page wins over the website logo
  setOpt('acf_nab_staff_logo', '/fx/newlogo.png'); await m.reload();
  ok(await m.locator('.logo-chip img').getAttribute('src') === '/fx/newlogo.png', 'ACF logo used');
  ok(await m.locator('.logo-chip img').evaluate(i => i.complete && i.naturalWidth === 320), 'ACF logo loads');
  setOpt('acf_nab_staff_logo', ''); await m.reload();
  ok(await m.locator('.logo-chip img').getAttribute('src') === '/fx/logo.svg', 'empty ACF field falls back to website logo');
  await m.goto(B + '/staff/settings'); ok(m.url().endsWith('/staff/'), 'no settings screen in the portal');

  // ── Tickets: member opens one, staff answer, member replies, it gets closed ──
  const st = () => JSON.parse(require('fs').readFileSync(__dirname + '/state.json', 'utf8'));
  const sarah = await as(10); await sarah.goto(B + '/support/');
  await sarah.selectOption('#nabSfCategory', 'Cancellation'); await sarah.fill('#nabSfSubject', 'I want to cancel');
  await sarah.fill('#nabSfMessage', 'Hi, I want to cancel my membership. Can I get this week back?');
  await sarah.setInputFiles('#nabSfFiles', { name: 'statement.pdf', mimeType: 'application/pdf', buffer: Buffer.from('<?php echo 1; ?>') });
  ok((await sarah.textContent('#nabSfFilesList')).includes('statement.pdf'), 'member picked a file');
  await sarah.click('#nabSfSubmit'); await sarah.waitForTimeout(700);
  ok((await sarah.textContent('#nabSfError')).includes("doesn't look like a real .pdf"), 'fake PDF refused: ' + (await sarah.textContent('#nabSfError')));
  ok(!Object.values(st().pmeta).some(x => x._num), 'nothing saved when a file is refused');
  await sarah.click('#nabSfFilesList button');
  await sarah.setInputFiles('#nabSfFiles', __dirname + '/fixtures/faq.pdf'); await sarah.click('#nabSfSubmit');
  await sarah.waitForSelector('#nabSfSuccess', { state: 'visible' });
  const num = parseInt((await sarah.textContent('#nabSfTicketId')).replace(/\D/g, ''), 10);
  ok(num > 1000, 'member opened ticket #' + num);
  ok(st().mail.some(x => x[0] === 'sarah.thompson@example.com' && x[1] === 'We got your request #' + num), 'member got "we got your request" email');
  ok(st().mail.some(x => x[0] === 'mark@nab.ca' && x[1].startsWith('New ticket #' + num) && x[2].includes('Files attached: faq.pdf')), 'manager told about the new ticket and its file');
  await sarah.click('.nab-support-tab[data-tab=my-tickets]'); await sarah.waitForSelector('.nab-ticket-item');
  ok((await sarah.textContent('#nabTicketsList')).includes('I want to cancel') && (await sarah.textContent('#nabTicketsList')).includes('Received'), 'member sees ticket in My tickets');

  await s.goto(B + '/staff/tickets');
  ok((await s.textContent('.nav')).match(/Tickets\s*1/), 'sidebar badge shows 1');
  ok(await s.locator(`#ticketTable tr:has-text("#${num}")`).count() === 1, 'ticket in staff list');
  await s.locator(`#ticketTable tr:has-text("#${num}") [data-take]`).click(); await s.waitForTimeout(500);
  ok((await s.locator(`#ticketTable tr:has-text("#${num}")`).textContent()).includes('You'), 'staff took the ticket');
  await s.locator(`#ticketTable tr:has-text("#${num}") a`).click(); await s.waitForSelector('#tThread');
  ok((await s.textContent('#tThread')).includes('Can I get this week back'), 'ticket page shows member message');
  ok((await s.textContent('#tThread')).includes('took the ticket'), 'take shows as an event');
  const staffPdf = await s.locator('#tThread .file-link').getAttribute('href');
  ok((await s.textContent('#tThread .file-link')).includes('faq.pdf'), 'staff see the member file');
  const pdfRes = await s.request.get(B + staffPdf);
  ok(pdfRes.status() === 200 && (await pdfRes.body()).toString().startsWith('%PDF') && pdfRes.headers()['content-disposition'].includes('faq.pdf'), 'staff can open the file');
  ok(require('fs').readdirSync(__dirname + '/uploads/nab-staff-docs/tickets').some(f => f.endsWith('.pdf') && f !== 'faq.pdf'), 'file stored under a random name in the private folder');
  const guestPdf = await (await br.newContext()).request.get(B + staffPdf);
  ok(guestPdf.status() === 403, 'logged out visitor cannot open the file (' + guestPdf.status() + ')');
  await s.click('#tTabs [data-mode=note]'); await s.fill('#tText', 'She called about this yesterday too.');
  await s.setInputFiles('#tFiles', __dirname + '/fixtures/policy.txt'); ok((await s.textContent('#tFileList')).includes('policy.txt'), 'staff picked a file');
  await s.click('#tSend'); await s.waitForTimeout(500);
  ok(await s.locator('#tThread .note-msg').count() === 1 && (await s.textContent('#tThread .note-msg')).includes('policy.txt'), 'internal note added with its file');
  ok((await s.textContent('#tFileList')) === '', 'picked files cleared after sending');
  await s.click('#tTabs [data-mode=reply]'); await s.click('#tSuggest'); await s.waitForSelector('#tAi:not([hidden])');
  const sug = await s.inputValue('#tText');
  ok(sug.includes('Hi Sarah') && !sug.includes('—'), 'AI suggestion filled in the reply');
  const aiReq = st().calls.filter(c => c[0] === 'POST' && c[1].includes('openai')).pop()[2].messages[1].content;
  ok(aiReq.includes('Can I get this week back') && aiReq.includes('She called about this'), 'AI read the conversation and the note');
  await s.fill('#tText', 'Hi Sarah,\n\nThanks for letting us know. Cancelling needs 30 days notice, so your last payment will be in early January.\n\nKind regards,\nJessica');
  await s.click('#tSend'); await s.waitForTimeout(600);
  ok((await s.textContent('#tStatusBadge')) === 'Waiting on member', 'status after reply: Waiting on member');
  let S2 = st(); const rep = S2.mail.find(x => x[0] === 'sarah.thompson@example.com' && x[1].startsWith('Re: I want to cancel'));
  ok(rep && rep[2].includes('30 days notice') && rep[2].includes('ticket=' + num), 'member emailed the reply with a link to the ticket');
  ok(S2.notes.some(n => n[0] === 10 && n[1] === 'New reply on ticket #' + num), 'member gets a portal notification');
  await s.screenshot({ path: __dirname + '/shots/ticket.png', fullPage: true });

  await sarah.goto(B + '/support/?ticket=' + num); await sarah.waitForSelector('#nabTvThread .nab-tv-msg.team');
  const view = await sarah.textContent('#nabTicketView');
  ok(view.includes('Jessica, NAB Solutions') && view.includes('30 days notice'), 'member sees our reply');
  ok(!view.includes('She called about this') && !view.includes('took the ticket') && !view.includes('policy.txt'), 'member never sees notes, their files or events');
  const memPdf = await sarah.locator('#nabTvThread .nab-tv-file').getAttribute('href');
  ok((await sarah.request.get(B + memPdf)).status() === 200, 'member can open their own file');
  const st0 = st(); const tid1 = Object.keys(st0.pmeta).find(k => st0.pmeta[k]._num == num);
  const noteFid = Object.keys(st0.pmeta[tid1]._files).find(f => st0.pmeta[tid1]._files[f].name === 'policy.txt');
  ok((await sarah.request.get(B + '/wp-admin/admin-ajax.php?action=nab_staff_member_file&ticket=' + num + '&f=' + noteFid + '&_wpnonce=n-nab_staff_member_file-10')).status() === 404, 'member cannot open a file on an internal note');
  ok((await sarah.textContent('#nabTvBadge')) === 'Waiting on you', 'member sees Waiting on you');
  await sarah.fill('#nabTvText', 'OK thanks. Please go ahead and cancel.'); await sarah.click('#nabTvSend'); await sarah.waitForTimeout(600);
  ok((await sarah.textContent('#nabTvThread')).includes('Please go ahead') && (await sarah.textContent('#nabTvBadge')) === 'Received', 'member reply reopens the ticket');
  ok(st().mail.some(x => x[0] === 'jessica@nab.ca' && x[1] === 'New reply on #' + num), 'assignee emailed about the member reply');
  await sarah.screenshot({ path: __dirname + '/shots/support.png', fullPage: true });
  ok(!sarah.errs.length, 'no JS errors on member Support Center ' + sarah.errs.join(';'));

  const other = await as(11);
  const peek = await other.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_support_ticket', nonce: 'n-nab_support_action-11', num: String(num) } });
  ok((await peek.json()).success === false, 'another member cannot open the ticket');
  const poke = await other.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_support_reply', nonce: 'n-nab_support_action-11', num: String(num), text: 'hi' } });
  ok((await poke.json()).success === false, 'another member cannot reply on it');
  ok((await other.request.get(B + memPdf.replace('-10', '-11'))).status() === 404, 'another member cannot open the file');

  await s.reload(); await s.selectOption('#s-ticket select[data-field=priority]', 'high'); await s.waitForTimeout(400);
  await s.selectOption('#s-ticket select[data-field=assignee]', '3'); await s.waitForTimeout(500);
  ok(st().mail.some(x => x[0] === 'mark@nab.ca' && x[1] === 'Ticket assigned to you: #' + num), 'new assignee emailed');
  ok((await s.textContent('#tThread')).includes('assigned the ticket to Mark T.') && (await s.textContent('#tThread')).includes('priority to High'), 'changes logged on the ticket');
  await m.goto(B + '/staff/ticket?t=' + num); await m.selectOption('#s-ticket select[data-field=status]', 'closed'); await m.waitForTimeout(500);
  ok((await m.textContent('#tMsg')).includes('emailed'), 'staff told the member was emailed');
  ok(st().mail.some(x => x[0] === 'sarah.thompson@example.com' && x[1] === 'Your ticket #' + num + ' is closed' && x[2].includes('new request')), 'member emailed that the ticket is closed');
  ok(st().notes.some(n => n[0] === 10 && n[1] === 'Ticket #' + num + ' closed'), 'member gets a "closed" notification');
  await sarah.reload(); await sarah.waitForSelector('#nabTvBadge');
  ok((await sarah.textContent('#nabTvBadge')) === 'Closed' && await sarah.locator('#nabTvReply').isHidden(), 'closed ticket: member cannot reply');
  const late = await sarah.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_support_reply', nonce: 'n-nab_support_action-10', num: String(num), text: 'one more' } });
  ok((await late.json()).data.message.includes('closed'), 'server refuses a reply on a closed ticket');

  const odd = await other.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_support_submit', nonce: 'n-nab_support_action-11', first: 'Sam', last: 'Lee', email: 'sam.lee@example.com', category: 'Technical Concern', subject: "Can't log in & reset", message: "It says it's wrong & I tried twice" } });
  const oddNum = (await odd.json()).data.ticket_id;
  await s.goto(B + '/staff/tickets?view=all'); ok((await s.textContent('#ticketTable')).includes("Can't log in & reset"), 'apostrophe and & show as typed in the list');
  await s.goto(B + '/staff/ticket?t=' + oddNum); ok((await s.textContent('#tThread')).includes("It says it's wrong & I tried twice"), 'message shows as typed');
  ok(st().mail.some(x => x[1] === 'We got your request #' + oddNum && x[2].includes("Can&#039;t log in &amp; reset")), 'email subject line escaped once');
  await m.goto(B + '/staff/ticket?t=' + oddNum); await Promise.all([m.waitForNavigation(), m.click('#tDelete')]);

  // Staff log a ticket for a phone call
  await s.goto(B + '/staff/tickets?new=1&email=sam.lee@example.com');
  ok(await s.inputValue('#newTicketBox [name=email]') === 'sam.lee@example.com', 'new ticket form prefilled from lookup link');
  await s.fill('#newTicketBox [name=subject]', 'Called about a missed payment'); await s.selectOption('#newTicketBox [name=category]', 'Billing Issue');
  await s.fill('#newTicketBox [name=message]', 'Sam called. Payment did not go through on Friday.');
  await Promise.all([s.waitForNavigation(), s.click('#newTicketBox [type=submit]')]);
  ok(s.url().includes('/staff/ticket') && (await s.textContent('#tThread')).includes('logged this ticket'), 'staff ticket created and opened');
  const num2 = parseInt(new URL(s.url()).searchParams.get('t'), 10);
  ok(st().mail.some(x => x[0] === 'sam.lee@example.com' && x[1] === 'We got your request #' + num2), 'member emailed for a logged ticket');
  ok((await s.textContent('.tside')).includes('NAB-0011'), 'ticket shows the member details');
  await s.fill('#tText', 'Hi Sam, here is the payment screen.'); await s.setInputFiles('#tFiles', __dirname + '/fixtures/newlogo.png');
  await s.selectOption('#tAfter', 'resolved'); await s.click('#tSend'); await s.waitForTimeout(700);
  ok(await s.locator('#tThread .file-thumb img').evaluate(i => i.complete && i.naturalWidth > 0), 'staff reply shows the photo');
  ok((await s.textContent('#tStatusBadge')) === 'Resolved', 'reply sent as Resolved');
  const resMail = st().mail.filter(x => x[0] === 'sam.lee@example.com' && x[1].startsWith('Re: Called about'));
  ok(resMail.length === 1 && resMail[0][2].includes('marked this ticket as resolved') && resMail[0][2].includes('newlogo.png'), 'one reply email says resolved and names the file');
  ok(st().notes.some(n => n[0] === 11 && n[1] === 'Ticket #' + num2 + ' resolved'), 'member gets a "resolved" notification');
  await other.goto(B + '/support/?ticket=' + num2); await other.waitForSelector('#nabTvThread .nab-tv-thumb img');
  ok(await other.locator('#nabTvThread .nab-tv-thumb img').evaluate(i => i.complete && i.naturalWidth > 0), 'member sees the photo we sent');
  await other.fill('#nabTvText', ''); await other.setInputFiles('#nabTvFiles', __dirname + '/fixtures/billing.docx'); await other.click('#nabTvSend'); await other.waitForTimeout(700);
  ok((await other.textContent('#nabTvThread')).includes('billing.docx') && (await other.textContent('#nabTvBadge')) === 'Received', 'member replies with only a file, ticket opens again');
  await other.setInputFiles('#nabTvFiles', Array.from({ length: 6 }, (_, i) => ({ name: 'p' + i + '.png', mimeType: 'image/png', buffer: Buffer.from('x') })));
  ok((await other.textContent('#nabTvError')).includes('up to 5'), 'more than 5 files refused in the page');
  await other.setInputFiles('#nabTvFiles', { name: 'big.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(3 * 1048576, 65) });
  ok((await other.textContent('#nabTvError')).includes('bigger than 2 MB'), 'file over the server limit refused in the page: ' + (await other.textContent('#nabTvError')));
  await other.setInputFiles('#nabTvFiles', [1, 2].map(i => ({ name: 'half' + i + '.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(1.2 * 1048576, 65) })));
  ok((await other.textContent('#nabTvError')).includes('Together'), 'files together over the server limit refused in the page');
  ok((await other.textContent('#nabTvFilesList')) === '', 'refused files are not kept');
  const six = await other.request.post(B + '/wp-admin/admin-ajax.php', { multipart: Object.assign({ action: 'nab_support_reply', nonce: 'n-nab_support_action-11', num: String(num2), text: 'x' }, ...Array.from({ length: 6 }, (_, i) => ({ ['files[' + i + ']']: { name: 'p' + i + '.txt', mimeType: 'text/plain', buffer: Buffer.from('hi') } }))) });
  ok((await six.json()).data.message.includes('up to 5'), 'server refuses more than 5 files');
  const exe = await other.request.post(B + '/wp-admin/admin-ajax.php', { multipart: { action: 'nab_support_reply', nonce: 'n-nab_support_action-11', num: String(num2), text: 'x', 'files[0]': { name: 'run.php', mimeType: 'text/plain', buffer: Buffer.from('<?php') } } });
  ok((await exe.json()).data.message.includes("can't be attached"), 'server refuses a .php file');
  await other.screenshot({ path: __dirname + '/shots/support-files.png', fullPage: true });
  ok(!other.errs.length, 'no JS errors for the member with files ' + other.errs.join(';'));

  // Search and views
  await s.goto(B + '/staff/tickets?view=all&q=%23' + num2); ok(await s.locator('#ticketTable tbody tr').count() === 1, 'search by number');
  await s.goto(B + '/staff/tickets?view=all&q=sarah.thompson'); ok(await s.locator('#ticketTable tbody tr').count() >= 1 && !(await s.textContent('#ticketTable')).includes('missed payment'), 'search by email');
  await s.goto(B + '/staff/tickets?view=all&q=Thompson'); ok((await s.textContent('#ticketTable')).includes('I want to cancel'), 'search by member name');
  await s.goto(B + '/staff/tickets?view=all&q=missed'); ok((await s.textContent('#ticketTable')).includes('missed payment'), 'search by words');
  await s.goto(B + '/staff/tickets?view=done'); ok((await s.textContent('#ticketTable')).includes('I want to cancel'), 'closed ticket in Resolved view');
  await s.goto(B + '/staff/tickets?view=mine'); ok((await s.textContent('#ticketTable')).includes('missed payment') && !(await s.textContent('#ticketTable')).includes('I want to cancel'), 'Mine view');
  await s.screenshot({ path: __dirname + '/shots/tickets.png', fullPage: true });
  await s.goto(B + '/staff/ticket?t=' + num2); await s.click('#tResolve'); await s.waitForTimeout(500);
  ok(st().mail.some(x => x[0] === 'sam.lee@example.com' && x[1] === 'Your ticket #' + num2 + ' is resolved'), 'Mark resolved emails the member');

  await s.goto(B + '/staff/lookup?q=NAB-1364'); await s.waitForTimeout(1200);
  ok((await s.textContent('#pTickets')).includes('#' + num), 'member lookup lists their tickets');
  const sn3 = await s.evaluate(() => NABSTAFF.nonce);
  const tid2 = Object.keys(st().posts).find(k => st().pmeta[k] && st().pmeta[k]._num == num2);
  ok((await (await s.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_staff', do: 'ticket_delete', nonce: sn3, id: tid2 } })).json()).success === false, 'staff cannot delete tickets');
  await m.goto(B + '/staff/ticket?t=' + num2); await Promise.all([m.waitForNavigation(), m.click('#tDelete')]);
  ok(!st().posts[tid2], 'manager deleted the ticket');
  ok(require('fs').readdirSync(__dirname + '/uploads/nab-staff-docs/tickets').filter(f => /\.(png|docx)$/.test(f)).length === 0, 'deleting a ticket deletes its files');
  await m.goto(B + '/staff/ticket?t=' + num2); ok((await m.textContent('main')).includes("doesn't exist"), 'deleted ticket page says so');
  ok(!s.errs.length && !m.errs.length, 'no JS errors on tickets ' + s.errs.concat(m.errs).join(';'));

  // Member and guest are kept out
  const mem = await as(10, ''); ok(!(await mem.content()).includes('Staff Portal</span>'), 'member cannot open staff portal');
  const memAjax = await mem.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'nab_staff', do: 'member_search', nonce: 'n-nab_staff-10', q: 'sam' } });
  ok((await memAjax.json()).success === false, 'member blocked from ajax');
  const g = await fetch(B + '/staff/', { redirect: 'manual' }); ok(g.status === 302 && g.headers.get('location').includes('/login'), 'guest sent to login');

  await br.close(); console.log(fails ? `${fails} FAILED` : 'ALL PASSED'); process.exit(fails ? 1 : 0);
})();
