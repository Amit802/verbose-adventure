/**
 * NAB Member Portal — Card Rewards Checker (v1.24.0, wallet layout v1.25.0)
 * Data: window.nabRewardsData (printed by templates/page-nab-card-rewards.php).
 * The member's cards are saved with the nab_rewards_save AJAX action; all
 * maths runs here.
 *
 * How a card's rate is found for a purchase (first match wins):
 *   1. the store's group (brand), e.g. PC cards at Shoppers Drug Mart
 *   2. a category the member chose (Tangerine)
 *   3. the store's category, e.g. groceries
 *   4. the card's base rate
 * Cash cards: amount x rate%. Points cards: amount x points per $1, each
 * point worth cpp cents, always shown as an estimate (Matthew, Nov 2026:
 * points are not guaranteed cash back). A store that only takes some
 * networks (Costco: Mastercard) marks the other cards as not accepted.
 * All text from data or the member is set with textContent.
 */
(function(){
'use strict';

var D = window.nabRewardsData;
if(!D) return;
var $ = function(id){ return document.getElementById(id); };
if(!$('crForm')) return;

var CARDS = D.cards || {};
var CATS = D.cats || {};
var STORES = D.merchants || [];
var mine = { cards: (D.mine && D.mine.cards) || [], custom: (D.mine && D.mine.custom) || [] };
var NET = { visa:'Visa', mastercard:'Mastercard', amex:'Amex' };
var NET_LONG = { visa:'Visa', mastercard:'Mastercard', amex:'American Express' };
var SHORT = { grocery:'groceries', dining:'dining', gas:'gas', drugstore:'drugstores', transit:'transit', streaming:'streaming', recurring:'bills', entertainment:'entertainment', home:'home improvement', furniture:'furniture', other:'everything' };
var BRAND = { loblaw:'Loblaw stores', shoppers:'Shoppers', sobeys:'Sobeys stores', costco_gas:'Costco gas', costco_online:'Costco.ca', costco:'Costco', esso:'Esso and Mobil', homehardware:'Home Hardware', cineplex:'Cineplex' };

/* ── Helpers ──────────────────────────────────────────── */
var cad2 = new Intl.NumberFormat('en-CA', { style:'currency', currency:'CAD', minimumFractionDigits:2, maximumFractionDigits:2 });
var int0 = new Intl.NumberFormat('en-CA', { maximumFractionDigits:0 });
function money(v){ return cad2.format(+v || 0); }
function pct(v){ return (Math.round(v * 100) / 100) + '%'; }
function el(tag, cls, text){ var e = document.createElement(tag); if(cls) e.className = cls; if(text != null) e.textContent = text; return e; }
function icon(name, size){ var s = el('span'); s.style.display = 'inline-flex'; s.innerHTML = typeof window.nabIcon === 'function' ? window.nabIcon(name, size || 16) : ''; return s; }
function lc(s){ return String(s || '').toLowerCase(); }
function catLabel(k){ return CATS[k] || CATS.other || 'Everything else'; }
function fee(v){ return v > 0 ? money(v).replace('.00', '') + ' a year' : 'No annual fee'; }
function rateText(card, r){ return card.kind === 'points' ? r + 'x' : pct(r); }

/* ── Card picture ─────────────────────────────────────── */
var NFC = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M8.5 7.5a6 6 0 0 1 0 9"/><path d="M12 5a9.5 9.5 0 0 1 0 14"/><path d="M15.5 2.5a13 13 0 0 1 0 19"/></svg>';
function cardArt(card, size){
  var art = card.art && card.art.length ? card.art : ['#475467', '#1D2939'];
  var c = el('div', 'cr-cc' + (size ? ' ' + size : '') + (art[2] === 'dark' ? ' dark' : ''));
  c.style.setProperty('--c1', art[0]); c.style.setProperty('--c2', art[1]);
  c.setAttribute('aria-hidden', 'true');
  var issuer = card.custom ? 'Your card' : card.issuer;
  var name = card.name;
  if(!card.custom && name.indexOf(issuer + ' ') === 0) name = name.slice(issuer.length + 1);
  c.appendChild(el('div', 'cr-cc-issuer', issuer));
  c.appendChild(el('div', 'cr-cc-name', name));
  var nfc = el('span', 'cr-cc-nfc'); nfc.innerHTML = NFC; c.appendChild(nfc);
  c.appendChild(el('div', 'cr-cc-chip'));
  var bottom = el('div', 'cr-cc-bottom');
  bottom.appendChild(el('span', 'cr-cc-num', '••••  ••••'));
  bottom.appendChild(el('span', 'cr-cc-net' + (card.network === 'amex' ? ' amex' : ''), size && card.network === 'amex' ? 'Amex' : (NET_LONG[card.network] || card.network)));
  c.appendChild(bottom);
  return c;
}

/** Short line under a card: its best rates and its base rate, e.g. "4% groceries, gas · 1% base". */
function summary(card){
  if(card.custom) return card.base > 0 ? pct(card.base) + ' cash back on everything' : 'No rewards';
  var by = {};
  function add(rate, label){ rate = +rate; if(rate <= card.base) return; (by[rate] = by[rate] || []).push(label); }
  Object.keys(card.brands || {}).forEach(function(b){ add(card.brands[b], 'at ' + (BRAND[b] || b)); });
  Object.keys(card.cats || {}).forEach(function(k){ add(card.cats[k], SHORT[k] || k); });
  if(card.choose) add(card.choose.rate, 'in ' + card.choose.n + ' categories you pick');
  var parts = Object.keys(by).map(Number).sort(function(a, b){ return b - a; }).slice(0, 2).map(function(r){
    return rateText(card, r) + ' ' + by[r].join(', ');
  });
  parts.push(rateText(card, card.base) + ' base');
  return parts.join(' · ');
}

/* ── Cards ────────────────────────────────────────────── */
function ownedIds(){ return mine.cards.map(function(c){ return c.id; }); }
function cardFor(own){
  if(own.custom){
    return { id: own.id, name: own.name, issuer: 'Your card', network: own.network, fee: 0, kind:'cash', base: +own.rate || 0, cats:{}, brands:{}, caps:{}, note:'', art: null, custom:true };
  }
  var c = CARDS[own.id]; if(!c) return null;
  var o = {}; for(var k in c) o[k] = c[k];
  o.id = own.id; o.picks = own.picks || [];
  return o;
}
function myCards(){
  var out = [];
  mine.cards.forEach(function(c){ var x = cardFor(c); if(x) out.push(x); });
  mine.custom.forEach(function(c){ out.push(cardFor({ custom:true, id:c.id, name:c.name, network:c.network, rate:c.rate })); });
  return out;
}

/** What a card earns on this purchase. */
function earn(card, store, amount){
  var r = { card: card, ok: true, value: 0, how: '', cap: '', est: '' };
  if(store.only && store.only.indexOf(card.network) < 0){
    r.ok = false;
    r.how = store.name + ' takes ' + store.only.map(function(n){ return NET[n] || n; }).join(' and ') + ' only.';
    return r;
  }
  var rate = card.base, where = 'everything else', key = '';
  var brands = card.brands || {}, cats = card.cats || {};
  var ch = card.choose, picks = card.picks || [];
  if(store.brand && brands[store.brand] != null){
    rate = +brands[store.brand]; where = 'purchases at ' + store.name; key = store.brand;
  } else if(ch && picks.indexOf(store.cat) > -1){
    rate = +ch.rate; where = lc(catLabel(store.cat)) + (card.preview ? ' (if you choose it as a 2% category)' : ' (a category you chose)'); key = store.cat;
  } else if(cats[store.cat] != null){
    rate = +cats[store.cat]; where = lc(catLabel(store.cat)); key = store.cat;
  }
  if(key && card.caps && card.caps[key]) r.cap = card.caps[key];
  if(card.kind === 'points'){
    var pts = amount * rate, cpp = +card.cpp || 1;
    r.value = pts * cpp / 100;
    r.points = true;
    r.how = rate + ' ' + (card.unit || 'points') + ' per $1 on ' + where + ': ' + int0.format(Math.round(pts)) + ' points, worth about ' + money(r.value) + '.';
    r.est = card.valueNote || 'Points value is an estimate and depends on how you use them.';
  } else {
    r.value = amount * rate / 100;
    r.how = rate > 0 ? pct(rate) + ' cash back on ' + where + ': ' + money(amount) + ' x ' + pct(rate) + ' = ' + money(r.value) + '.' : 'This card earns no rewards.';
  }
  if(ch && !picks.length && !card.preview) r.how += ' Choose your 2% categories under the card to include them.';
  return r;
}
function byValue(a, b){ if(a.ok !== b.ok) return a.ok ? -1 : 1; return (b.value - a.value) || ((a.card.fee || 0) - (b.card.fee || 0)); }

/* ── Saving ───────────────────────────────────────────── */
var saveTimer = null;
function save(){
  clearTimeout(saveTimer);
  $('crSaved').textContent = 'Saving...';
  saveTimer = setTimeout(function(){
    if(typeof nabPortal === 'undefined'){ $('crSaved').textContent = 'Session error. Please refresh the page.'; return; }
    var body = new FormData();
    body.append('action', 'nab_rewards_save'); body.append('nonce', nabPortal.nonce);
    body.append('data', JSON.stringify({ cards: mine.cards, custom: mine.custom.map(function(c){ return { name:c.name, network:c.network, rate:c.rate }; }) }));
    fetch(nabPortal.ajax, { method:'POST', credentials:'same-origin', body: body }).then(function(r){ return r.json(); }).then(function(res){
      if(res && res.success){
        if(res.data && res.data.saved){ mine.custom = res.data.saved.custom; }
        $('crSaved').textContent = 'Saved to your account.';
      } else {
        $('crSaved').textContent = (res && res.data && res.data.message) || 'Your cards could not be saved. Please try again.';
      }
    }).catch(function(){ $('crSaved').textContent = 'Your cards could not be saved. Check your connection and try again.'; });
  }, 400);
}

/* ── Wallet ───────────────────────────────────────────── */
var openPicks = {}; // Tangerine: category chips shown for these cards
function renderMine(){
  var box = $('crMine'); box.textContent = '';
  var list = myCards();
  $('crCount').innerHTML = '';
  var cnt = $('crCount');
  if(list.length){ var b = el('b', '', String(list.length)); cnt.appendChild(b); cnt.appendChild(document.createTextNode(list.length === 1 ? ' card' : ' cards')); }
  list.forEach(function(card){
    var slot = el('div', 'cr-slot');
    slot.appendChild(cardArt(card));
    slot.appendChild(el('div', 'cr-slot-name', card.name));
    slot.appendChild(el('div', 'cr-slot-sum', summary(card)));
    var meta = el('div', 'cr-slot-sum', card.custom ? 'Added by you' : fee(card.fee));
    slot.appendChild(meta);
    if(card.choose){
      var ch = card.choose, wrap = el('div', 'cr-picks');
      var open = !card.picks.length || openPicks[card.id];
      var line = el('div', 'cr-picks-l');
      line.appendChild(document.createTextNode(card.picks.length ? 'Your ' + pct(ch.rate) + ' categories: ' + card.picks.map(catLabel).join(', ') + '. ' : 'Pick your ' + pct(ch.rate) + ' categories so we can include them. '));
      var tog = el('button', 'cr-link', open ? (card.picks.length ? 'Done' : '') : 'Change'); tog.type = 'button';
      tog.setAttribute('aria-expanded', open ? 'true' : 'false');
      tog.addEventListener('click', function(){ openPicks[card.id] = !open; renderMine(); });
      if(tog.textContent) line.appendChild(tog);
      wrap.appendChild(line);
      if(open) wrap.appendChild(el('div', 'cr-picks-l', ch.note || ''));
      var chips = el('div', 'cr-chips'); chips.hidden = !open; chips.setAttribute('role', 'group'); chips.setAttribute('aria-label', 'Your ' + pct(ch.rate) + ' categories');
      ch.options.forEach(function(opt){
        var on = card.picks.indexOf(opt) > -1;
        var cb = el('button', 'cr-chip', catLabel(opt)); cb.type = 'button'; cb.setAttribute('aria-pressed', on ? 'true' : 'false');
        cb.addEventListener('click', function(){
          var own = mine.cards.filter(function(c){ return c.id === card.id; })[0]; if(!own) return;
          own.picks = own.picks || [];
          var i = own.picks.indexOf(opt);
          if(i > -1) own.picks.splice(i, 1);
          else { if(own.picks.length >= (ch.max || ch.n)) own.picks.shift(); own.picks.push(opt); }
          openPicks[card.id] = true; renderAll(); save();
        });
        chips.appendChild(cb);
      });
      wrap.appendChild(chips); slot.appendChild(wrap);
    }
    var act = el('div', 'cr-slot-act');
    if(card.url){ var a = el('a', 'cr-link', 'Card details'); a.href = card.url; a.target = '_blank'; a.rel = 'noopener noreferrer'; act.appendChild(a); }
    var x = el('button', 'cr-link danger', 'Remove'); x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + card.name);
    x.addEventListener('click', function(){
      if(card.custom) mine.custom = mine.custom.filter(function(c){ return c.id !== card.id; });
      else mine.cards = mine.cards.filter(function(c){ return c.id !== card.id; });
      renderAll(); save();
    });
    act.appendChild(x); slot.appendChild(act);
    box.appendChild(slot);
  });
  var add = el('button', 'cr-add'); add.type = 'button'; add.id = 'crAddTile';
  var plus = el('span', 'cr-add-plus'); plus.appendChild(icon('plus', 24)); add.appendChild(plus);
  add.appendChild(el('span', '', list.length ? 'Add another card' : 'Add your first card'));
  add.addEventListener('click', openPicker);
  var slot2 = el('div', 'cr-slot'); slot2.appendChild(add);
  if(!list.length) slot2.appendChild(el('div', 'cr-slot-sum', 'Pick the cards in your wallet from our list of Canadian cards.'));
  box.appendChild(slot2);
}

/* ── Add a card (dialog) ──────────────────────────────── */
var lastFocus = null;
function openPicker(){
  lastFocus = document.activeElement;
  $('crPicker').hidden = false; document.body.style.overflow = 'hidden';
  $('crCardSearch').value = ''; renderList(); $('crCardSearch').focus();
}
function closePicker(){
  $('crPicker').hidden = true; document.body.style.overflow = '';
  if(lastFocus && document.body.contains(lastFocus)) lastFocus.focus(); else $('crAddBtn').focus();
}
function renderList(){
  var q = lc($('crCardSearch').value).trim(), have = ownedIds(), box = $('crList');
  box.textContent = '';
  var ids = Object.keys(CARDS).filter(function(id){
    var c = CARDS[id];
    return !q || lc(c.name + ' ' + c.issuer).indexOf(q) > -1;
  });
  if(!ids.length){ box.appendChild(el('div', 'cr-opt-none', 'No card matches that. You can add it below.')); return; }
  ids.forEach(function(id){
    var c = CARDS[id], owned = have.indexOf(id) > -1;
    var row = el('div', 'cr-opt'); row.setAttribute('role', 'listitem');
    row.appendChild(cardArt(c, 'mini'));
    var txt = el('div', 'cr-opt-txt');
    txt.appendChild(el('div', 'cr-opt-name', c.name));
    txt.appendChild(el('div', 'cr-opt-meta', summary(c)));
    txt.appendChild(el('div', 'cr-opt-meta', c.issuer + ' · ' + (NET[c.network] || c.network) + ' · ' + fee(c.fee)));
    var b = el('button', 'cr-btn cr-btn-sm', owned ? 'Added' : 'Add'); b.type = 'button'; b.disabled = owned;
    if(owned) b.insertBefore(icon('check', 14), b.firstChild);
    b.setAttribute('aria-label', (owned ? 'Already added: ' : 'Add ') + c.name);
    b.addEventListener('click', function(){
      if(ownedIds().indexOf(id) > -1) return;
      mine.cards.push({ id:id, picks:[] });
      renderAll(); save(); renderList();
    });
    row.appendChild(txt); row.appendChild(b); box.appendChild(row);
  });
}
$('crAddBtn').addEventListener('click', openPicker);
$('crPickerClose').addEventListener('click', closePicker);
$('crPicker').addEventListener('mousedown', function(e){ if(e.target === this) closePicker(); });
document.addEventListener('keydown', function(e){ if(e.key === 'Escape' && !$('crPicker').hidden) closePicker(); });
$('crCardSearch').addEventListener('input', renderList);
$('crCustom').addEventListener('submit', function(e){
  e.preventDefault();
  var f = this.elements, name = f.name.value.trim(), rate = parseFloat(f.rate.value || '0');
  var err = $('crCustomErr'); err.textContent = '';
  if(!name){ err.textContent = 'Enter the card\'s name.'; f.name.focus(); return; }
  if(!isFinite(rate) || rate < 0 || rate > 10){ err.textContent = 'Cash back should be between 0% and 10%.'; f.rate.focus(); return; }
  if(mine.custom.length >= 5){ err.textContent = 'You can add up to 5 cards that aren\'t on the list.'; return; }
  mine.custom.push({ id:'custom-new-' + Date.now(), name:name.slice(0, 60), network:f.network.value, rate:Math.round(rate * 100) / 100 });
  f.name.value = ''; f.rate.value = '';
  renderAll(); save(); closePicker();
});

/* ── Store search ─────────────────────────────────────── */
var storeIn = $('crStore'), sug = $('crSuggest'), catSel = $('crCat'), amountIn = $('crAmount');
var active = -1, shown = [];
function findStore(name){ var n = lc(name).trim(); if(!n) return null; for(var i = 0; i < STORES.length; i++){ if(lc(STORES[i].name) === n) return STORES[i]; } return null; }
function closeSug(){ sug.hidden = true; storeIn.setAttribute('aria-expanded', 'false'); storeIn.removeAttribute('aria-activedescendant'); active = -1; }
function pickStore(s){ storeIn.value = s.name; catSel.value = s.cat; closeSug(); update(); }
function renderSug(){
  var q = lc(storeIn.value).trim();
  sug.textContent = ''; active = -1;
  if(!q){ closeSug(); return; }
  var starts = [], has = [];
  STORES.forEach(function(s){ var n = lc(s.name); if(n.indexOf(q) === 0) starts.push(s); else if(n.indexOf(q) > -1) has.push(s); });
  shown = starts.concat(has).slice(0, 8);
  if(!shown.length){ closeSug(); return; }
  shown.forEach(function(s, i){
    var b = el('button'); b.type = 'button'; b.setAttribute('role', 'option'); b.id = 'crSug' + i;
    b.appendChild(document.createTextNode(s.name)); b.appendChild(el('span', '', catLabel(s.cat)));
    b.addEventListener('mousedown', function(e){ e.preventDefault(); pickStore(s); });
    sug.appendChild(b);
  });
  sug.hidden = false; storeIn.setAttribute('aria-expanded', 'true');
}
function moveSug(d){
  if(sug.hidden || !shown.length) return;
  active = (active + d + shown.length) % shown.length;
  [].forEach.call(sug.children, function(b, i){ b.classList.toggle('on', i === active); });
  storeIn.setAttribute('aria-activedescendant', 'crSug' + active);
}
storeIn.addEventListener('input', function(){ renderSug(); var s = findStore(storeIn.value); if(s) catSel.value = s.cat; update(); });
storeIn.addEventListener('keydown', function(e){
  if(e.key === 'ArrowDown'){ e.preventDefault(); moveSug(1); }
  else if(e.key === 'ArrowUp'){ e.preventDefault(); moveSug(-1); }
  else if(e.key === 'Enter'){ e.preventDefault(); if(active > -1) pickStore(shown[active]); else closeSug(); }
  else if(e.key === 'Escape'){ closeSug(); }
});
storeIn.addEventListener('blur', function(){ setTimeout(closeSug, 120); });
catSel.addEventListener('change', update);
amountIn.addEventListener('input', update);
document.querySelectorAll('#crPopular [data-store]').forEach(function(b){
  b.addEventListener('click', function(){ var s = findStore(b.getAttribute('data-store')); if(s) pickStore(s); });
});
$('crForm').addEventListener('submit', function(e){ e.preventDefault(); });

/* ── Results ──────────────────────────────────────────── */
function currentStore(){
  var s = findStore(storeIn.value), cat = catSel.value;
  if(s){
    // The member may change the type of store; the store's own group rules still apply.
    return { name:s.name, cat:cat, brand:s.brand || '', only:s.only || null, tip:s.tip || '' };
  }
  var typed = storeIn.value.trim();
  return { name: typed || catLabel(cat), cat:cat, brand:'', only:null, tip: cat === 'recurring' ? 'Bill rates only count when the bill is charged to your card automatically every month.' : '' };
}
function rankRow(r, opts){
  var li = el('li', 'cr-row' + (opts.best ? ' best' : '') + (r.ok ? '' : ' no'));
  li.appendChild(cardArt(r.card, 'mini'));
  var mid = el('div');
  var nm = el('div', 'cr-row-name', r.card.name);
  if(opts.best) nm.appendChild(el('span', 'cr-badge', 'Best'));
  mid.appendChild(nm);
  if(opts.meta) mid.appendChild(el('div', 'cr-opt-meta', opts.meta));
  mid.appendChild(el('div', 'cr-row-how', r.how));
  if(r.est) mid.appendChild(el('div', 'cr-row-est', r.est));
  if(r.cap) mid.appendChild(el('div', 'cr-row-cap', r.cap));
  if(opts.max && r.ok){ var rb = el('div', 'cr-rbar'), ri = el('i'); ri.style.width = Math.max(2, Math.round(r.value / opts.max * 100)) + '%'; rb.appendChild(ri); mid.appendChild(rb); }
  if(opts.vs) mid.appendChild(compareBox(opts.vs, r, opts.amount));
  if(opts.actions){ mid.appendChild(opts.actions); }
  li.appendChild(mid);
  var v = el('div', 'cr-row-v' + (opts.more ? ' more' : ''));
  if(r.ok){ v.textContent = (r.points ? '~' : '') + money(r.value); if(opts.vsub) v.appendChild(el('small', '', opts.vsub)); else if(r.points) v.appendChild(el('small', '', 'in points')); }
  else { v.textContent = 'Not taken'; }
  li.appendChild(v);
  return li;
}
/** Your card vs this card, side by side, with the difference per purchase and over a year. */
function compareBox(mineR, theirR, amount){
  var box = el('div', 'cr-cmp'), max = Math.max(mineR.value, theirR.value) || 1;
  function line(cls, label, v, pts){
    var row = el('div', 'cr-cmp-row ' + cls), bar = el('div', 'cr-cmp-bar'), i = el('i');
    i.style.width = Math.max(2, Math.round(v / max * 100)) + '%'; bar.appendChild(i);
    row.appendChild(el('span', 'cr-cmp-l', label)); row.appendChild(bar); row.appendChild(el('span', 'cr-cmp-v', (pts ? '~' : '') + money(v)));
    return row;
  }
  var mineRow = line('mine', 'Your card', mineR.value, mineR.points); mineRow.title = mineR.card.name; box.appendChild(mineRow);
  box.appendChild(line('them', 'This card', theirR.value, theirR.points));
  var diff = theirR.value - mineR.value, sum = el('div', 'cr-cmp-sum', money(diff) + ' more on this purchase. ');
  sum.appendChild(el('span', '', 'About ' + money(diff * 12).replace('.00', '') + ' more a year if you spend ' + money(amount) + ' here every month.'));
  box.appendChild(sum);
  return box;
}
function tipBox(text){
  var t = el('div', 'cr-tip'); t.appendChild(icon('info', 16)); t.appendChild(el('span', '', text)); return t;
}

function update(){
  var err = $('crErr'); err.textContent = '';
  var amount = parseFloat(amountIn.value);
  var hero = $('crHero'); hero.textContent = '';
  var rankCard = $('crRankCard'), moreCard = $('crMoreCard');
  if(!isFinite(amount) || amount < 1 || amount > 100000){
    err.textContent = 'Enter an amount between $1 and $100,000.';
    hero.appendChild(el('div', 'cr-hero-empty', 'Enter how much you plan to spend to see your best card.'));
    rankCard.hidden = true; moreCard.hidden = true;
    return;
  }
  amount = Math.round(amount * 100) / 100;
  var store = currentStore();
  var ranked = myCards().map(function(c){ return earn(c, store, amount); }).sort(byValue);
  var okList = ranked.filter(function(r){ return r.ok; });
  var best = okList[0] || null;

  // Hero
  if(!ranked.length){
    hero.appendChild(el('div', 'cr-hero-l', 'Your best card at ' + store.name));
    hero.appendChild(el('div', 'cr-hero-card', 'Add your cards first'));
    hero.appendChild(el('div', 'cr-hero-empty', 'Add the credit cards in your wallet in step 1. Then we\'ll show which one to use for ' + money(amount) + ' at ' + store.name + '.'));
  } else if(!best){
    hero.appendChild(el('div', 'cr-hero-l', 'Your best card at ' + store.name));
    hero.appendChild(el('div', 'cr-hero-card', 'None of your cards are taken here'));
    hero.appendChild(el('div', 'cr-hero-empty', ranked[0].how + ' You could pay with debit, or see the cards below.'));
  } else {
    var top = el('div', 'cr-hero-top');
    top.appendChild(cardArt(best.card, 'mid'));
    var tt = el('div');
    tt.appendChild(el('div', 'cr-hero-l', 'Use this card at ' + store.name));
    tt.appendChild(el('div', 'cr-hero-card', best.card.name));
    top.appendChild(tt); hero.appendChild(top);
    var v = el('div', 'cr-hero-v', (best.points ? '~' : '') + money(best.value));
    v.appendChild(el('small', '', (best.points ? 'in points on ' : 'back on ') + money(amount)));
    hero.appendChild(v);
    hero.appendChild(el('div', 'cr-hero-how', best.how));
    if(best.est) hero.appendChild(el('div', 'cr-hero-est', best.est));
    if(best.cap) hero.appendChild(el('div', 'cr-hero-how', best.cap));
    if(okList.length > 1){
      var second = okList[1], diff = best.value - second.value;
      hero.appendChild(el('div', 'cr-hero-foot', diff > 0.004 ? 'That\'s about ' + money(diff) + ' more than your next best card, the ' + second.card.name + '.' : 'Your ' + second.card.name + ' earns about the same here.'));
    }
  }
  if(store.tip) hero.appendChild(tipBox(store.tip));

  // All my cards
  var list = $('crRank'); list.textContent = '';
  if(ranked.length > 1 || (ranked.length === 1 && !best)){
    rankCard.hidden = false;
    $('crRankSub').textContent = money(amount) + ' at ' + store.name + ', best first';
    ranked.forEach(function(r, i){ list.appendChild(rankRow(r, { best: i === 0 && r.ok && okList.length > 1, max: best ? best.value : 0 })); });
  } else {
    rankCard.hidden = true;
  }

  // Cards that would earn more
  var have = ownedIds(), floor = best ? best.value + 0.005 : 0;
  var others = Object.keys(CARDS).filter(function(id){ return have.indexOf(id) < 0; })
    .map(function(id){
      // A card the member doesn't have: if they could choose this store's category, assume they would.
      var ch = CARDS[id].choose;
      var c = cardFor({ id:id, picks: ch && ch.options.indexOf(store.cat) > -1 ? [store.cat] : [] });
      c.preview = true;
      return earn(c, store, amount);
    })
    .filter(function(r){ return r.ok && r.value > 0 && r.value >= floor; })
    .sort(byValue).slice(0, 3);
  var box = $('crMore'); box.textContent = '';
  var anyPaid = false;
  if(!ranked.length){
    $('crMoreTitle').textContent = 'Cards that earn the most at ' + store.name;
    $('crMoreSub').textContent = 'From the cards on our list, for ' + money(amount);
  } else {
    $('crMoreTitle').textContent = 'Cards that would earn more here';
    $('crMoreSub').textContent = best ? 'Compared with your ' + best.card.name + ' for ' + money(amount) + ' at ' + store.name : 'Cards on our list that are taken at ' + store.name;
  }
  if(!others.length){
    box.appendChild(el('li', 'cr-empty', best ? 'Your ' + best.card.name + ' is already one of the best cards on our list for this purchase.' : 'No card on our list earns rewards here.'));
  }
  others.forEach(function(r){
    var acts = el('div', 'cr-row-act');
    if(r.card.url){ var a = el('a', 'cr-link', 'See card details'); a.href = r.card.url; a.target = '_blank'; a.rel = 'noopener noreferrer'; acts.appendChild(a); }
    if(r.card.apply){
      anyPaid = true;
      var ap = el('a', 'cr-btn cr-btn-sm cr-btn-primary', 'Apply'); ap.href = r.card.apply; ap.target = '_blank'; ap.rel = 'noopener noreferrer sponsored';
      acts.appendChild(ap); acts.appendChild(el('span', 'cr-paid', 'Paid link'));
    }
    var meta = r.card.issuer + ' · ' + fee(r.card.fee);
    var vsub = best ? '+' + money(r.value - best.value) + ' more' : (r.points ? 'in points' : 'back');
    box.appendChild(rankRow(r, { meta: meta, actions: acts, more: !!best, vsub: vsub, vs: best, amount: amount }));
  });
  var lead = $('crLead');
  if(best && others.length){
    var top = others[0];
    lead.textContent = '';
    lead.appendChild(document.createTextNode('Your ' + best.card.name + ' earns ' + (best.points ? 'about ' : '') + money(best.value) + ' here. The ' + top.card.name + ' would earn '));
    lead.appendChild(el('b', '', (top.points ? 'about ' : '') + money(top.value) + ' (' + money(top.value - best.value) + ' more)'));
    lead.appendChild(document.createTextNode('.'));
    lead.hidden = false;
  } else { lead.hidden = true; }
  $('crDisclose').hidden = !anyPaid;
  moreCard.hidden = false;
}

function renderAll(){
  renderMine();
  update();
}
renderAll();
})();
