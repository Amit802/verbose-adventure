<?php
/**
 * Template Name: NAB Card Rewards Checker
 * Members pick the credit cards they already have, search a store, enter an
 * amount, and see which card earns the most there, how it was worked out,
 * and other cards that would earn more at that store.
 *
 * Data:   inc/card-rewards.php (cards, stores, the member's saved cards).
 * Script: assets/js/nab-card-rewards.js (enqueued in inc/ajax-handlers.php)
 *
 * @package NAB_Member_Portal
 * @since   1.24.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! is_user_logged_in() ) { wp_redirect( wp_login_url( get_permalink() ) ); exit; }
if ( ! headers_sent() ) {
    header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
}
do_action( 'litespeed_control_set_nocache', 'Card rewards shows the member\'s own cards' );

$uid   = get_current_user_id();
$cards = nab_rewards_cards();
$cats  = nab_rewards_categories();

// Only what the browser needs from each card.
$card_data = [];
foreach ( $cards as $id => $c ) {
    $card_data[ $id ] = [
        'name'    => $c['name'],
        'issuer'  => $c['issuer'],
        'network' => $c['network'],
        'fee'     => (float) $c['fee'],
        'kind'    => $c['kind'],
        'unit'    => $c['unit'] ?? '',
        'cpp'     => (float) ( $c['cpp'] ?? 1 ),
        'base'    => (float) $c['base'],
        'cats'    => (object) ( $c['cats'] ?? [] ),
        'brands'  => (object) ( $c['brands'] ?? [] ),
        'choose'  => $c['choose'] ?? null,
        'caps'    => (object) ( $c['caps'] ?? [] ),
        'note'    => $c['note'] ?? '',
        'url'     => esc_url_raw( $c['url'] ?? '' ),
        'apply'   => esc_url_raw( $c['apply_url'] ?? '' ),
        'art'     => array_values( (array) ( $c['art'] ?? [] ) ),
        'valueNote' => $c['value_note'] ?? '',
    ];
}

$nav       = nab_get_nav_links();
$match_url = nab_resolve_url( $nav['card-match'] ?? '#' );
$checked   = nab_rewards_checked_date();
$next      = nab_rewards_next_check_date();

$data = [
    'cards'     => $card_data,
    'cats'      => array_map( function ( $c ) { return $c['label']; }, $cats ),
    'merchants' => array_values( nab_rewards_merchants() ),
    'mine'      => nab_rewards_get_member( $uid ),
    'matchUrl'  => $match_url !== '#' ? $match_url : '',
];

$networks = [ 'visa' => 'Visa', 'mastercard' => 'Mastercard', 'amex' => 'American Express' ];

nab_head_open( 'Card Rewards Checker | NAB Member Portal' );
?>
<style>
body.nab-rewards-page{
  --cr-bg:var(--nab-bg);--cr-card:var(--nab-surface);--cr-line:var(--nab-line);--cr-line2:var(--nab-line-soft);
  --cr-text:var(--nab-text);--cr-muted:var(--nab-text-2);--cr-faint:var(--nab-text-3);
  --cr-blue:var(--nab-brand);--cr-blue2:var(--nab-brand-strong);--cr-green:var(--nab-good);--cr-red:var(--nab-bad);
  --cr-accent:var(--nab-accent,#F28C28);
  background:var(--cr-bg)!important;color:var(--cr-text);-webkit-font-smoothing:antialiased
}
body.nab-rewards-page [hidden]{display:none!important}
.nab-rewards-page .nab-topbar-title{display:flex;align-items:center;gap:10px}
.cr-wrap{max-width:1080px;margin:0 auto;padding-bottom:40px}
.cr-head{margin-bottom:18px}
.cr-eyebrow{font-size:12px;font-weight:600;color:var(--cr-faint);text-transform:uppercase;letter-spacing:.08em;margin-bottom:4px}
.cr-title{font-size:28px;line-height:1.15;font-weight:750;letter-spacing:-.02em;margin:0 0 6px}
.cr-sub{font-size:15.5px;color:var(--cr-muted);margin:0;max-width:620px;line-height:1.5}

.cr-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;font:inherit;font-size:13px;font-weight:600;line-height:1;padding:10px 14px;border-radius:10px;border:1px solid var(--cr-line);background:#fff;color:var(--cr-text);cursor:pointer;text-decoration:none;white-space:nowrap}
.cr-btn:hover{background:#F8F9FB;border-color:#D9DEE6}
.cr-btn:disabled{opacity:.6;cursor:default}
.cr-btn-primary{background:var(--cr-blue);border-color:var(--cr-blue);color:#fff}
.cr-btn-primary:hover{background:var(--cr-blue2);border-color:var(--cr-blue2);color:#fff}
.cr-btn-accent{background:var(--cr-accent);border-color:var(--cr-accent);color:#fff;box-shadow:0 6px 16px rgba(242,140,40,.28)}
.cr-btn-accent:hover{filter:brightness(.95);background:var(--cr-accent);border-color:var(--cr-accent);color:#fff}
.cr-btn-sm{padding:7px 10px;font-size:12.5px}
.cr-link{font:inherit;font-size:12.5px;font-weight:600;color:var(--cr-blue);background:none;border:0;padding:0;cursor:pointer;text-decoration:none}
.cr-link:hover{text-decoration:underline}
.cr-link.danger{color:var(--cr-faint)}
.cr-link.danger:hover{color:var(--cr-red)}

.cr-card{background:var(--cr-card);border:1px solid var(--cr-line);border-radius:16px;padding:20px 22px;margin-bottom:16px}
.cr-card-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.cr-card-title{font-size:17.5px;font-weight:700;margin:0;display:flex;align-items:center;gap:8px}
.cr-step{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:999px;background:#EEF4FA;color:var(--cr-blue);font-size:12px;font-weight:700}
.cr-card-sub{font-size:14px;color:var(--cr-muted);margin-top:3px}
.cr-head-r{display:flex;align-items:center;gap:12px}
.cr-count{font-size:13px;color:var(--cr-muted)}
.cr-count b{color:var(--cr-text)}

/* ── Card picture (looks like a real card) ── */
.cr-cc{--c1:#3A3D42;--c2:#111214;position:relative;aspect-ratio:1.586/1;border-radius:16px;padding:18px 20px;color:#fff;background:linear-gradient(135deg,var(--c1) 0%,var(--c2) 100%);overflow:hidden;box-shadow:0 14px 28px -10px rgba(16,24,40,.45),0 2px 6px rgba(16,24,40,.12);display:flex;flex-direction:column;box-sizing:border-box;isolation:isolate}
.cr-cc::before{content:"";position:absolute;inset:0;z-index:-1;background:radial-gradient(120% 80% at 0% 0%,rgba(255,255,255,.22),rgba(255,255,255,0) 55%),radial-gradient(90% 70% at 100% 100%,rgba(0,0,0,.25),rgba(0,0,0,0) 60%)}
.cr-cc::after{content:"";position:absolute;right:-30%;top:-60%;width:90%;height:160%;z-index:-1;background:rgba(255,255,255,.05);transform:rotate(25deg)}
.cr-cc.dark{color:#1D2939}
.cr-cc-issuer{font-size:12.5px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;line-height:1.2;padding-right:36px}
.cr-cc-name{font-size:14px;font-weight:600;letter-spacing:.01em;line-height:1.3;margin-top:4px;padding-right:20px;opacity:.95}
.cr-cc-nfc{position:absolute;top:16px;right:18px;opacity:.9}
.cr-cc-chip{width:46px;height:34px;border-radius:7px;margin-top:14px;flex:0 0 auto;background:linear-gradient(135deg,#F6E3A1 0%,#E2C26A 45%,#C99E3E 100%);position:relative;box-shadow:inset 0 0 0 1px rgba(120,85,20,.35)}
.cr-cc-chip::before{content:"";position:absolute;left:33%;right:33%;top:0;bottom:0;border-left:1px solid rgba(120,85,20,.45);border-right:1px solid rgba(120,85,20,.45)}
.cr-cc-chip::after{content:"";position:absolute;top:50%;left:0;right:0;border-top:1px solid rgba(120,85,20,.45)}
.cr-cc-bottom{margin-top:auto;display:flex;justify-content:space-between;align-items:flex-end;gap:10px}
.cr-cc-num{font-size:15px;font-weight:600;letter-spacing:.18em;opacity:.9;white-space:nowrap}
.cr-cc-net{font-size:13px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;white-space:nowrap}
.cr-cc-net.amex{font-size:11.5px;letter-spacing:.1em}
/* small picture for lists */
.cr-cc.mini{width:64px;flex:0 0 64px;border-radius:7px;padding:6px 7px;box-shadow:0 3px 8px -3px rgba(16,24,40,.4)}
.cr-cc.mini .cr-cc-issuer,.cr-cc.mini .cr-cc-name,.cr-cc.mini .cr-cc-nfc,.cr-cc.mini .cr-cc-num{display:none}
.cr-cc.mini .cr-cc-chip{width:13px;height:10px;border-radius:2px;margin-top:4px}
.cr-cc.mini .cr-cc-net{font-size:6.5px;letter-spacing:.04em}
.cr-cc.mid{width:116px;flex:0 0 116px;border-radius:10px;padding:9px 10px}
.cr-cc.mid .cr-cc-issuer{font-size:8px;padding-right:12px}
.cr-cc.mid .cr-cc-name,.cr-cc.mid .cr-cc-nfc,.cr-cc.mid .cr-cc-num{display:none}
.cr-cc.mid .cr-cc-chip{width:20px;height:15px;border-radius:3px;margin-top:8px}
.cr-cc.mid .cr-cc-net{font-size:8px}

/* ── Wallet ── */
.cr-wallet{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:22px 20px}
.cr-slot{min-width:0}
.cr-slot-name{font-size:16.5px;font-weight:700;color:var(--cr-blue2);margin:12px 0 2px;line-height:1.3}
.cr-slot-sum{font-size:14.5px;color:var(--cr-muted);line-height:1.5}
.cr-slot-act{display:flex;gap:14px;align-items:center;margin-top:6px}
.cr-add{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;aspect-ratio:1.586/1;border:2px dashed #D5DCE5;border-radius:16px;background:transparent;font:inherit;font-size:14.5px;font-weight:650;color:#344054;cursor:pointer;width:100%;box-sizing:border-box}
.cr-add:hover{border-color:#B9C6D6;background:#FAFBFC}
.cr-add-plus{width:52px;height:52px;border-radius:14px;background:#F2EEE8;color:var(--cr-blue2);display:flex;align-items:center;justify-content:center}
.cr-picks{margin-top:10px}
.cr-picks-l{font-size:13.5px;color:var(--cr-muted);margin-bottom:6px;line-height:1.4}
.cr-chips{display:flex;flex-wrap:wrap;gap:6px}
.cr-chip{font:inherit;font-size:13.5px;font-weight:600;padding:5px 9px;border-radius:999px;border:1px solid var(--cr-line);background:#fff;color:var(--cr-text);cursor:pointer}
.cr-chip:hover{border-color:#CFE0EF;background:#F7FAFD}
.cr-chip[aria-pressed="true"]{border-color:var(--cr-blue);background:#F2F7FC;color:var(--cr-blue)}
.cr-saved{font-size:12px;color:var(--cr-faint);min-height:16px;margin-top:14px}
.cr-net{display:inline-block;font-size:10.5px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;padding:2px 6px;border-radius:5px;background:#F1F3F6;color:#475467;margin-right:6px;vertical-align:1px}

/* ── Add a card (dialog) ── */
.cr-modal{position:fixed;inset:0;z-index:100000;background:rgba(16,24,40,.45);display:flex;align-items:flex-start;justify-content:center;padding:6vh 16px 16px;overflow:auto}
.cr-dialog{background:#fff;border-radius:18px;width:100%;max-width:620px;box-shadow:0 24px 60px rgba(16,24,40,.3);overflow:hidden}
.cr-dialog-head{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:18px 20px 12px}
.cr-dialog-head h2{font-size:18px;font-weight:750;margin:0}
.cr-x{flex:0 0 auto;width:34px;height:34px;border-radius:9px;border:1px solid transparent;background:none;color:var(--cr-faint);cursor:pointer;display:inline-flex;align-items:center;justify-content:center}
.cr-x:hover{background:#F2F4F7;color:var(--cr-text)}
.cr-dialog-search{padding:0 20px 12px}
.cr-list{max-height:min(52vh,420px);overflow:auto;border-top:1px solid var(--cr-line2)}
.cr-opt{display:flex;align-items:center;gap:12px;padding:10px 20px;border-bottom:1px solid var(--cr-line2)}
.cr-opt-txt{flex:1;min-width:0}
.cr-opt-name{font-size:15px;font-weight:650;line-height:1.3}
.cr-opt-meta{font-size:13.5px;color:var(--cr-muted);margin-top:2px;line-height:1.4}
.cr-opt-none{padding:16px 20px;font-size:13px;color:var(--cr-muted)}
.cr-custom{padding:14px 20px 18px;background:#FAFBFC;border-top:1px solid var(--cr-line)}
.cr-custom-grid{display:grid;grid-template-columns:1.5fr 1fr .8fr auto;gap:8px;align-items:end}

/* ── Form fields ── */
.cr-field{display:block;font-size:14px;font-weight:600;color:#475467;margin-bottom:14px;position:relative}
.cr-input,.cr-select{display:block;width:100%;box-sizing:border-box;height:44px;margin-top:6px;padding:0 12px;border:1px solid #D9DEE6;border-radius:10px;font:inherit;font-size:15px;color:var(--cr-text);background:#fff;outline:none;-webkit-appearance:none;appearance:none}
.cr-select{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%236B7685' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:32px}
.cr-custom .cr-input,.cr-custom .cr-select{margin-top:4px;height:38px;font-size:14px}
.cr-input:focus,.cr-select:focus{border-color:var(--cr-blue);box-shadow:0 0 0 3px rgba(13,92,155,.12)}
.cr-unit{position:relative;display:block}
.cr-unit .cr-input{padding-left:26px}
.cr-unit::before{content:"$";position:absolute;left:12px;top:50%;transform:translateY(-50%);margin-top:3px;color:var(--cr-faint);font-weight:600;font-size:14px;pointer-events:none}
.cr-unit.pct .cr-input{padding-left:12px;padding-right:26px}
.cr-unit.pct::before{content:none}
.cr-unit.pct::after{content:"%";position:absolute;right:10px;top:50%;transform:translateY(-50%);margin-top:2px;color:var(--cr-faint);font-weight:600;font-size:14px;pointer-events:none}
.cr-err{font-size:12.5px;font-weight:600;color:#B42328;margin:6px 0 0}
.cr-err:empty{display:none}
.cr-grid2{display:grid;grid-template-columns:1.3fr 1fr;gap:0 12px}
.cr-suggest{position:absolute;left:0;right:0;top:100%;margin-top:4px;z-index:20;background:#fff;border:1px solid var(--cr-line);border-radius:12px;box-shadow:0 12px 28px rgba(16,24,40,.12);max-height:260px;overflow:auto;padding:4px}
.cr-suggest button{display:flex;width:100%;justify-content:space-between;gap:10px;align-items:center;font:inherit;font-size:14px;font-weight:500;text-align:left;padding:9px 10px;border:0;border-radius:8px;background:none;color:var(--cr-text);cursor:pointer}
.cr-suggest button span{font-size:13px;color:var(--cr-faint);font-weight:500}
.cr-suggest button:hover,.cr-suggest button.on{background:#F2F7FC}
.cr-popular{display:flex;flex-wrap:wrap;gap:6px;margin:-4px 0 14px}

/* ── Result ── */
.cr-main{display:grid;grid-template-columns:minmax(0,.95fr) minmax(0,1.05fr);gap:16px;align-items:start}
.cr-main>.cr-card,.cr-side>.cr-card:last-child{margin-bottom:0}
.cr-side{display:grid;gap:16px}
.cr-hero{border:0;color:#fff;padding:22px 24px;background:var(--nab-brand-strong);box-shadow:var(--nab-shadow);margin:0}
.cr-hero-top{display:flex;gap:16px;align-items:center}
.cr-hero-l{font-size:13px;font-weight:600;color:rgba(255,255,255,.72)}
.cr-hero-card{font-size:22px;font-weight:750;letter-spacing:-.01em;line-height:1.25;margin-top:3px}
.cr-hero-v{font-size:38px;font-weight:800;letter-spacing:-.03em;line-height:1.1;margin:14px 0 4px;white-space:nowrap}
.cr-hero-v small{font-size:15.5px;font-weight:600;color:rgba(255,255,255,.72);letter-spacing:0;margin-left:6px}
.cr-hero-how{font-size:15px;color:rgba(255,255,255,.85);line-height:1.5;margin-top:6px}
.cr-hero-est{font-size:14px;color:rgba(255,255,255,.7);line-height:1.5;margin-top:4px}
.cr-hero-foot{margin-top:14px;padding-top:12px;border-top:1px solid rgba(255,255,255,.14);font-size:14px;color:rgba(255,255,255,.75);line-height:1.5}
.cr-hero-empty{font-size:14px;line-height:1.55;color:rgba(255,255,255,.85);margin-top:8px}
.cr-tip{display:flex;gap:10px;align-items:flex-start;font-size:14.5px;line-height:1.5;background:#FFF8EC;border:1px solid #F6E1BD;color:#6B4A0E;border-radius:12px;padding:10px 12px;margin-top:14px}
.cr-tip svg{flex:0 0 auto;margin-top:2px}

.cr-rank{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.cr-row{display:grid;grid-template-columns:64px minmax(0,1fr) auto;gap:12px;align-items:start;border:1px solid var(--cr-line);border-radius:12px;padding:12px}
.cr-row.best{border-color:#BFD8EE;background:#F7FBFE}
.cr-row.no{opacity:.65}
.cr-row-name{font-size:15.5px;font-weight:650;line-height:1.3;display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.cr-badge{font-size:10.5px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:#fff;background:var(--cr-blue);border-radius:5px;padding:2px 6px}
.cr-row-how{font-size:14.5px;color:var(--cr-muted);margin-top:3px;line-height:1.45}
.cr-row-est{font-size:13.5px;color:var(--cr-faint);margin-top:3px;line-height:1.45}
.cr-row-cap{font-size:13.5px;color:#8A6A1F;margin-top:4px;line-height:1.45}
.cr-row-v{font-size:19px;font-weight:750;text-align:right;white-space:nowrap}
.cr-row-v small{display:block;font-size:13px;font-weight:600;color:var(--cr-faint)}
.cr-row-v.more{color:var(--cr-green)}
.cr-row-act{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:8px}
.cr-paid{font-size:11px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:#946800;background:#FAF3DE;border-radius:5px;padding:2px 6px}
.cr-empty{font-size:14.5px;color:var(--cr-muted);background:#F8FAFC;border:1px dashed #D5DCE5;border-radius:12px;padding:14px;line-height:1.5;list-style:none}
.cr-disclose{font-size:12px;color:var(--cr-muted);line-height:1.5;margin:12px 0 0}

.cr-cmp{margin-top:10px;padding:10px 12px;border-radius:10px;background:#F7F9FC;border:1px solid var(--cr-line2)}
.cr-cmp-row{display:grid;grid-template-columns:minmax(0,150px) minmax(0,1fr) 72px;gap:10px;align-items:center;font-size:14px;margin:4px 0}
.cr-cmp-l{color:var(--cr-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cr-cmp-bar{height:12px;border-radius:999px;background:#E9EDF3;overflow:hidden}
.cr-cmp-bar i{display:block;height:100%;border-radius:999px;background:#98A2B3}
.cr-cmp-row.them .cr-cmp-bar i{background:var(--cr-green)}
.cr-cmp-row.them .cr-cmp-l{color:var(--cr-text);font-weight:650}
.cr-cmp-v{text-align:right;font-weight:700;white-space:nowrap}
.cr-cmp-row.them .cr-cmp-v{color:var(--cr-green)}
.cr-cmp-sum{font-size:14px;font-weight:650;color:var(--cr-text);margin-top:8px;line-height:1.45}
.cr-cmp-sum span{font-weight:500;color:var(--cr-muted)}
.cr-rbar{height:8px;border-radius:999px;background:#EEF1F5;overflow:hidden;margin-top:8px;max-width:340px}
.cr-rbar i{display:block;height:100%;border-radius:999px;background:var(--cr-blue)}
.cr-row.best .cr-rbar i{background:var(--cr-green)}
.cr-lead{font-size:15px;line-height:1.5;color:var(--cr-text);background:#F2F7FC;border:1px solid #D6E6F5;border-radius:12px;padding:12px 14px;margin:0 0 12px}
.cr-lead b{color:var(--cr-green)}
.cr-tips{margin:0;padding-left:18px;font-size:15px;line-height:1.6;color:#344054}
.cr-tips li{margin-bottom:6px}
.cr-fine{font-size:13.5px;color:var(--cr-faint);line-height:1.55;margin:12px 0 0}

@media(max-width:900px){
  .cr-main{grid-template-columns:1fr}
}
@media(max-width:640px){
  .cr-title{font-size:24px}
  .cr-card{padding:16px}
  .cr-hero{padding:20px 18px}
  .cr-hero-v{font-size:32px}
  .cr-input,.cr-select{font-size:16px}
  .cr-wallet{grid-template-columns:1fr}
  .cr-custom-grid{grid-template-columns:1fr 1fr}
  .cr-custom-grid .cr-custom-name{grid-column:1/-1}
  .cr-row{grid-template-columns:48px minmax(0,1fr);}
  .cr-row .cr-cc.mini{width:48px;flex-basis:48px}
  .cr-row-v{grid-column:2;text-align:left}
  .cr-row-v small{display:inline;margin-left:6px}
  .cr-cmp-row{grid-template-columns:minmax(0,96px) minmax(0,1fr) 62px;font-size:13.5px}
  .cr-modal{padding:0;align-items:stretch}
  .cr-dialog{border-radius:0;max-width:none;min-height:100%}
  .nab-rewards-page .nab-hamburger{position:absolute}
}
@media (prefers-reduced-motion:no-preference){
  .cr-slot .cr-cc{transition:transform .2s ease,box-shadow .2s ease}
  .cr-slot .cr-cc:hover{transform:translateY(-3px);box-shadow:0 20px 34px -12px rgba(16,24,40,.5),0 2px 6px rgba(16,24,40,.12)}
}
</style>
</head>
<body <?php body_class( 'nab-portal-body nab-rewards-page' ); ?>>
<?php wp_body_open(); ?>

<div class="nab-portal-wrap">
  <?php nab_render_sidebar( 'card-rewards' ); ?>

  <main class="nab-main">
    <header class="nab-topbar">
      <div class="nab-topbar-title"><?php echo nab_portal_icon_tile( 'gem', 'gold', 30 ); ?> Card Rewards Checker</div>
      <div class="nab-topbar-right">
        <?php if ( function_exists( 'nab_render_notification_bell' ) ) nab_render_notification_bell(); ?>
      </div>
    </header>

    <div class="nab-content">
      <div class="cr-wrap">

        <section class="cr-head">
          <div class="cr-eyebrow">Card rewards</div>
          <h1 class="cr-title">Which card should you use here?</h1>
          <p class="cr-sub">Add the credit cards in your wallet, then pick a store. We'll show which card gives you the most cash back or points there, and how we worked it out. We only need the card names, never your card numbers.</p>
        </section>

        <section class="cr-card" aria-labelledby="crWalletTitle">
          <div class="cr-card-head">
            <div>
              <h2 class="cr-card-title" id="crWalletTitle"><span class="cr-step">1</span> Your wallet</h2>
              <div class="cr-card-sub">Saved to your account, so you only do this once.</div>
            </div>
            <div class="cr-head-r">
              <span class="cr-count" id="crCount"></span>
              <button type="button" class="cr-btn cr-btn-accent" id="crAddBtn" aria-haspopup="dialog"><?php echo nab_portal_icon( 'plus', 16 ); ?> Add card</button>
            </div>
          </div>
          <div class="cr-wallet" id="crMine"></div>
          <div class="cr-saved" id="crSaved" aria-live="polite"></div>
        </section>

        <div class="cr-main">
          <section class="cr-card" aria-labelledby="crBuyTitle">
            <div class="cr-card-head">
              <h2 class="cr-card-title" id="crBuyTitle"><span class="cr-step">2</span> Where are you shopping?</h2>
            </div>
            <form id="crForm" novalidate autocomplete="off">
              <label class="cr-field" id="crStoreField">Store
                <input type="text" class="cr-input" id="crStore" name="store" placeholder="Search a store, e.g. Walmart" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="crSuggest">
                <div class="cr-suggest" id="crSuggest" role="listbox" hidden></div>
              </label>
              <div class="cr-popular" id="crPopular" aria-label="Popular stores">
                <?php foreach ( nab_rewards_popular() as $p ) : ?>
                <button type="button" class="cr-chip" data-store="<?php echo esc_attr( $p ); ?>"><?php echo esc_html( $p ); ?></button>
                <?php endforeach; ?>
              </div>
              <div class="cr-grid2">
                <label class="cr-field">Type of store
                  <select class="cr-select" id="crCat" name="cat">
                    <?php foreach ( $cats as $k => $c ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $c['label'] ); ?></option><?php endforeach; ?>
                  </select>
                </label>
                <label class="cr-field">Amount
                  <span class="cr-unit"><input type="number" class="cr-input" id="crAmount" name="amount" min="1" max="100000" step="0.01" inputmode="decimal" value="100"></span>
                </label>
              </div>
              <p class="cr-err" id="crErr" role="alert"></p>
            </form>
          </section>

          <div class="cr-side">
            <section class="cr-card cr-hero" id="crHero" aria-live="polite" aria-label="Best card"></section>
            <section class="cr-card" id="crRankCard" hidden>
              <div class="cr-card-head">
                <div>
                  <h2 class="cr-card-title">All your cards here</h2>
                  <div class="cr-card-sub" id="crRankSub"></div>
                </div>
              </div>
              <ol class="cr-rank" id="crRank"></ol>
            </section>
          </div>
        </div>

        <section class="cr-card" id="crMoreCard" hidden style="margin-top:16px">
          <div class="cr-card-head">
            <div>
              <h2 class="cr-card-title" id="crMoreTitle">Cards that would earn more here</h2>
              <div class="cr-card-sub" id="crMoreSub"></div>
            </div>
            <?php if ( $match_url !== '#' ) : ?>
            <a class="cr-btn cr-btn-sm" href="<?php echo esc_url( $match_url ); ?>"><?php echo nab_portal_icon( 'credit-card', 14 ); ?> Find a card for your credit</a>
            <?php endif; ?>
          </div>
          <p class="cr-lead" id="crLead" hidden></p>
          <ol class="cr-rank" id="crMore"></ol>
          <p class="cr-disclose" id="crDisclose" hidden>Cards are ranked only by what they earn at this store. Some Apply links are paid links: NAB may get paid if you're approved through them. That never changes the order.</p>
        </section>

        <section class="cr-card">
          <h2 class="cr-card-title" style="margin-bottom:12px">Good to know</h2>
          <ul class="cr-tips">
            <li>Rewards are only worth it if you pay your full balance every month. Card interest is around 20% a year, so carrying a balance costs far more than any cash back.</li>
            <li>Points are shown at an estimated dollar value. What they're really worth depends on how you use them, so treat them as an estimate, not guaranteed cash back.</li>
            <li>Stores are grouped by the bank, not by what you buy. Most cards count Walmart and Costco as general stores, so grocery rates usually don't apply there.</li>
            <li>Some higher rates stop after a yearly or monthly limit. We show the limit under the card when there is one.</li>
            <li>A card with an annual fee only pays off if your rewards add up to more than the fee.</li>
          </ul>
          <p class="cr-fine">These are estimates. Rates were checked on each bank's website on <?php echo esc_html( wp_date( 'F j, Y', strtotime( $checked . ' 12:00:00' ) ) ); ?>. We check them every 3 months (next by <?php echo esc_html( wp_date( 'F j, Y', strtotime( $next . ' 12:00:00' ) ) ); ?>) and sooner when a bank announces a change. Welcome bonuses and limited-time offers aren't included. Check with your card issuer before you rely on a rate. This is general information, not financial advice.</p>
        </section>

      </div>
    </div>
  </main>
</div>

<div class="cr-modal" id="crPicker" hidden>
  <div class="cr-dialog" role="dialog" aria-modal="true" aria-labelledby="crPickerTitle">
    <div class="cr-dialog-head">
      <h2 id="crPickerTitle">Add a card</h2>
      <button type="button" class="cr-x" id="crPickerClose" aria-label="Close"><?php echo nab_portal_icon( 'x', 18 ); ?></button>
    </div>
    <div class="cr-dialog-search">
      <input type="search" class="cr-input" id="crCardSearch" placeholder="Search by card or bank, e.g. TD or Costco" aria-label="Search cards" autocomplete="off">
    </div>
    <div class="cr-list" id="crList" role="list"></div>
    <form class="cr-custom" id="crCustom" novalidate>
      <div style="font-size:13px;font-weight:650;margin-bottom:8px">Card not on the list?</div>
      <div class="cr-custom-grid">
        <label class="cr-field cr-custom-name" style="margin:0">Card name<input class="cr-input" name="name" maxlength="60" placeholder="e.g. Home Trust Secured Visa" autocomplete="off"></label>
        <label class="cr-field" style="margin:0">Type
          <select class="cr-select" name="network">
            <?php foreach ( $networks as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="cr-field" style="margin:0">Cash back<span class="cr-unit pct"><input class="cr-input" name="rate" type="number" min="0" max="10" step="0.25" inputmode="decimal" placeholder="0"></span></label>
        <button type="submit" class="cr-btn cr-btn-sm" style="height:38px">Add</button>
      </div>
      <p class="cr-err" id="crCustomErr" role="alert"></p>
      <div style="font-size:12px;color:var(--cr-muted);margin-top:6px">Most secured cards earn no rewards. Leave cash back at 0 if yours doesn't.</div>
    </form>
  </div>
</div>

<?php nab_portal_print_icons_js( [ 'x', 'check', 'plus', 'info', 'triangle-alert', 'arrow-right' ] ); ?>
<script>
window.nabRewardsData = <?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP ); ?>;
</script>

<?php nab_footer_scripts(); ?>
<?php wp_footer(); ?>
</body>
</html>
