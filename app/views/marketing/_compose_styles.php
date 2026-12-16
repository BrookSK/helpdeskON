<?php /* Estilos da criação e da revisão de posts (cartões, prévia das redes). */ ?>
<style>
.cmp-card { border:1px solid var(--bs-border-color); border-radius:.6rem; background:#fff; padding:1rem; margin-bottom:1rem; }
.cmp-card h6 { font-size:.85rem; font-weight:600; margin-bottom:.75rem; }
.cmp-step { display:inline-flex; width:1.4rem; height:1.4rem; border-radius:50%; background:var(--primary,#00bfa6); color:#fff; font-size:.72rem; align-items:center; justify-content:center; margin-right:.35rem; }
.cmp-acc { border:1px solid var(--bs-border-color); border-radius:.5rem; padding:.55rem .65rem; cursor:pointer; transition:border-color .15s, box-shadow .15s; }
.cmp-acc.on { border-color:var(--primary,#00bfa6); box-shadow:0 0 0 2px rgba(0,191,166,.15); }
.cmp-acc img, .cmp-avatar { width:30px; height:30px; border-radius:50%; object-fit:cover; background:#e9ecef; flex-shrink:0; }
.cmp-avatar { display:inline-flex; align-items:center; justify-content:center; font-weight:600; font-size:.8rem; color:#555; position:relative; overflow:hidden; }
.cmp-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; border-radius:50%; }
.cmp-net { font-size:.95rem; }
.cmp-net-instagram { color:#d6249f; } .cmp-net-facebook { color:#1877f2; } .cmp-net-linkedin { color:#0a66c2; }
.cmp-net-youtube { color:#ff0000; } .cmp-net-tiktok { color:#000; } .cmp-net-twitter, .cmp-net-x { color:#000; }
.cmp-fmt { display:flex; flex-wrap:wrap; gap:.3rem; margin-top:.5rem; }
.cmp-fmt label { font-size:.75rem; border:1px solid var(--bs-border-color); border-radius:1rem; padding:.15rem .6rem; cursor:pointer; user-select:none; }
.cmp-fmt input { display:none; }
.cmp-fmt input:checked + span { color:#fff; }
.cmp-fmt label:has(input:checked) { background:var(--primary,#00bfa6); border-color:var(--primary,#00bfa6); color:#fff; }
.cmp-drop { border:2px dashed var(--bs-border-color); border-radius:.6rem; padding:1.2rem; text-align:center; color:#6c757d; cursor:pointer; }
.cmp-drop.over { border-color:var(--primary,#00bfa6); background:rgba(0,191,166,.05); }
.cmp-media { display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.75rem; }
.cmp-thumb { position:relative; width:92px; }
.cmp-thumb .box { width:92px; height:92px; border-radius:.4rem; overflow:hidden; background:#212529; display:flex; align-items:center; justify-content:center; color:#fff; }
.cmp-thumb .box img, .cmp-thumb .box video { width:100%; height:100%; object-fit:cover; }
.cmp-thumb .meta { font-size:.65rem; color:#6c757d; line-height:1.2; margin-top:2px; word-break:break-all; }
.cmp-thumb .acts { position:absolute; top:3px; right:3px; display:flex; gap:2px; }
.cmp-thumb .acts button { border:0; background:rgba(0,0,0,.6); color:#fff; width:20px; height:20px; border-radius:3px; font-size:.65rem; padding:0; }
.cmp-thumb .idx { position:absolute; top:3px; left:3px; background:rgba(0,0,0,.6); color:#fff; font-size:.65rem; border-radius:3px; padding:0 4px; }
.cmp-preview { position:sticky; top:1rem; }
.cmp-tabs { display:flex; flex-wrap:wrap; gap:.3rem; margin-bottom:.75rem; }
.cmp-tabs button { font-size:.75rem; border:1px solid var(--bs-border-color); background:#fff; border-radius:1rem; padding:.2rem .65rem; }
.cmp-tabs button.on { background:#212529; color:#fff; border-color:#212529; }
.cmp-tabs .dot { display:inline-block; width:7px; height:7px; border-radius:50%; margin-left:4px; }
.cmp-stage { background:#f1f3f5; border-radius:.6rem; padding:1rem .5rem; display:flex; justify-content:center; min-height:380px; }
.cmp-msgs { font-size:.78rem; margin-top:.6rem; }
.cmp-msgs div { padding:.25rem .5rem; border-radius:.3rem; margin-bottom:.25rem; }
.cmp-msgs .err { background:#fdecea; color:#b71c1c; } .cmp-msgs .warn { background:#fff8e1; color:#8d6e00; } .cmp-msgs .ok { background:#e8f5e9; color:#1b5e20; }
.cmp-footer { position:sticky; bottom:0; background:#fff; border-top:1px solid var(--bs-border-color); padding:.75rem 1rem; margin:0 -1rem; z-index:5; }
/* ---- mocks ---- */
.mk { max-width:100%; background:#fff; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; color:#111; font-size:13px; }
.mk-card { width:330px; border:1px solid #dbdbdb; border-radius:8px; overflow:hidden; }
.mk-head { display:flex; align-items:center; gap:8px; padding:8px 10px; }
.mk-head .n { font-weight:600; font-size:13px; line-height:1.1; }
.mk-head .s { font-size:11px; color:#666; }
.mk-media { position:relative; background:#000; overflow:hidden; }
.mk-media img, .mk-media video { width:100%; height:100%; display:block; }
.mk-media .empty { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; color:#adb5bd; font-size:12px; text-align:center; padding:1rem; }
.mk-dots { position:absolute; bottom:8px; left:0; right:0; display:flex; justify-content:center; gap:4px; }
.mk-dots span { width:6px; height:6px; border-radius:50%; background:rgba(255,255,255,.5); }
.mk-dots span.on { background:#fff; }
.mk-nav { position:absolute; top:50%; transform:translateY(-50%); background:rgba(255,255,255,.85); border:0; border-radius:50%; width:24px; height:24px; font-size:12px; padding:0; }
.mk-actions { display:flex; gap:14px; padding:8px 10px 4px; font-size:20px; }
.mk-cap { padding:2px 10px 10px; white-space:pre-wrap; word-break:break-word; }
.mk-more { color:#737373; }
.mk-phone { width:250px; aspect-ratio:9/16; border-radius:22px; overflow:hidden; position:relative; background:#000; color:#fff; box-shadow:0 6px 20px rgba(0,0,0,.25); }
.mk-phone .mk-media { position:absolute; inset:0; }
.mk-phone .top { position:absolute; top:8px; left:10px; right:10px; z-index:2; }
.mk-phone .bar { height:2px; background:rgba(255,255,255,.5); border-radius:2px; margin-bottom:8px; }
.mk-phone .bar i { display:block; height:100%; width:35%; background:#fff; }
.mk-phone .who { display:flex; align-items:center; gap:6px; font-size:12px; font-weight:600; text-shadow:0 1px 2px rgba(0,0,0,.6); }
.mk-phone .who .cmp-avatar, .mk-phone .who img { width:24px; height:24px; }
.mk-phone .side { position:absolute; right:8px; bottom:70px; display:flex; flex-direction:column; gap:14px; font-size:20px; z-index:2; text-shadow:0 1px 2px rgba(0,0,0,.6); }
.mk-phone .bottom { position:absolute; left:10px; right:46px; bottom:12px; z-index:2; font-size:12px; text-shadow:0 1px 2px rgba(0,0,0,.7); }
.mk-phone .bottom .cap { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; white-space:pre-wrap; }
.mk-phone .reply { position:absolute; left:10px; right:10px; bottom:12px; border:1px solid rgba(255,255,255,.7); border-radius:20px; padding:6px 12px; font-size:12px; z-index:2; }
.mk-li { width:340px; border:1px solid #e0dfdc; border-radius:8px; }
.mk-li .mk-cap { padding:2px 12px 8px; }
.mk-li .foot { display:flex; justify-content:space-around; border-top:1px solid #e0dfdc; padding:6px; color:#555; font-size:12px; }
.mk-doc { aspect-ratio:4/5; background:#f3f2ef; display:flex; flex-direction:column; align-items:center; justify-content:center; color:#555; gap:6px; }
.mk-yt { width:360px; }
.mk-yt .t { font-weight:600; font-size:14px; margin-top:8px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.crop-stage { position:relative; margin:0 auto; background:#000; cursor:grab; touch-action:none; }
.crop-stage canvas { width:100%; height:100%; display:block; }
@media (max-width: 991px) { .cmp-footer { margin:0; padding:.75rem 0; } }
</style>
