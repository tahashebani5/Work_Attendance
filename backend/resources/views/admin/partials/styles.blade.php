<style>
:root{--bg:#F4F6F3;--card:#fff;--line:#DCE3DB;--line2:#E6EBE5;--text:#15211E;--text2:#33413D;--muted:#5A6762;--primary:#0B6B5C;--primary2:#08473D;--tint:#E1F1EA;--side:#EAEFE9;--input:#C9D3CA;--red:#B42318;--red2:#9B1C12;--green:#0B6B5C;--orange:#8A4500;--amber:#D97706}
*{box-sizing:border-box}
body{margin:0;font-family:'IBM Plex Sans','IBM Plex Sans Arabic',system-ui,sans-serif;color:var(--text);background:var(--bg);font-size:14px}
[dir=rtl] body,[dir=rtl] input,[dir=rtl] select,[dir=rtl] textarea,[dir=rtl] button{font-family:'IBM Plex Sans Arabic','IBM Plex Sans',system-ui,sans-serif}
a{color:var(--primary)}a:hover{color:var(--primary2)}
:focus-visible{outline:2px solid var(--primary);outline-offset:2px}
input[type=radio],input[type=checkbox]:not(.switch){accent-color:var(--primary);width:18px;height:18px}
.shell{display:flex;min-height:100vh}
.main{flex:1;min-width:0;max-width:1320px;padding:28px 32px 48px;display:flex;flex-direction:column;gap:20px}

/* Sidebar */
.side{width:248px;flex-shrink:0;background:var(--side);border-inline-end:1px solid var(--line);color:var(--text2);padding:22px 14px;display:flex;flex-direction:column;gap:22px;position:sticky;top:0;height:100vh;overflow-y:auto}
.brand{display:flex;align-items:center;gap:10px;padding:0 8px}
.brand .logo{width:34px;height:34px;border-radius:10px;background:var(--primary);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.brand b{display:block;color:var(--text);font-size:16px}.brand small{font-size:12px;color:var(--muted)}
.menu{display:flex;flex-direction:column;gap:2px}
.menu .label{font-size:12.5px;font-weight:600;color:var(--muted);padding:0 10px 6px}
.menu a{display:flex;align-items:center;gap:10px;min-height:40px;padding:0 10px;border-radius:8px;color:var(--text2);text-decoration:none;font-weight:500}
.menu a svg{color:#6B7772;flex-shrink:0}
.menu a:hover{background:#E0E7DF;color:var(--text)}
.menu a.on{background:#fff;color:var(--primary2);font-weight:600;box-shadow:inset 3px 0 0 var(--primary)}
[dir=rtl] .menu a.on{box-shadow:inset -3px 0 0 var(--primary)}
.menu a.on svg{color:var(--primary)}
.menu a span{flex-grow:1}
.count{min-width:22px;height:20px;padding:0 7px;border-radius:999px;background:var(--red);color:#fff;font-size:12px;font-weight:600;display:inline-flex;align-items:center;justify-content:center;font-variant-numeric:tabular-nums}
.count.soft{background:#CFE6DF;color:var(--primary2)}
.me{margin-top:auto;border-top:1px solid var(--line);padding:16px 6px 0;display:flex;flex-direction:column;gap:12px}
.me .who{display:flex;align-items:center;gap:10px}
.me .av{background:#D5DED6;color:var(--text)}
.me b{display:block;color:var(--text);font-size:14px}.me small{font-size:12px;color:var(--muted)}
.me .row{display:flex;gap:8px}
.me button,.me a.lang{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;min-height:38px;border-radius:8px;border:1px solid var(--input);background:#fff;color:var(--text2);font-size:13px;font-weight:500;font-family:inherit;cursor:pointer;text-decoration:none}
.me button:hover,.me a.lang:hover{background:#F8FAF7;color:var(--text)}

/* Page header */
.ph{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px}
.ph .eyebrow{font-size:13px;font-weight:600;color:var(--primary)}
.ph h1{margin:0;font-size:30px;line-height:1.15;font-weight:700;letter-spacing:-.015em}
.ph .sub{font-size:13px;color:var(--muted)}
.ph .tools{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.crumb{font-size:13px;color:var(--muted)}.crumb a{text-decoration:none}

/* Building blocks */
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:22px 24px;display:flex;flex-direction:column;gap:18px;min-width:0}
.card h2{margin:0;font-size:17px;font-weight:600}
.card .hint{font-size:13px;color:var(--muted);font-weight:400}
.panel{background:var(--card);border:1px solid var(--line);border-radius:14px;overflow:clip;display:flex;flex-direction:column;min-width:0}
.panel .bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;padding:16px 18px}
.panel .bar h2{margin:0;font-size:17px;font-weight:600}
.scroll{overflow-x:auto;border-top:1px solid var(--line)}
.sub{font-size:12px;color:var(--muted)}
.muted{color:var(--muted)}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px 18px}
.cols{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start}
.cols>.wide{flex:3 1 520px;min-width:0}.cols>.narrow{flex:2 1 340px;min-width:0}

.pill{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font-size:13px;font-weight:600;white-space:nowrap}
.pill i{width:6px;height:6px;border-radius:50%;background:currentColor}
.g{background:#E1F1EA;color:#08473D}.o{background:#FBEEDC;color:#8A4500}.r{background:#FDECEA;color:#9B1C12}.n{background:#EEF0EE;color:#45534F}.bl{background:#E4ECF2;color:#2F4A5E}
.s{background:#fff;color:#45534F;box-shadow:inset 0 0 0 1px var(--input)}

.t{width:100%;border-collapse:separate;border-spacing:0;font-size:14px}
.t thead th{position:sticky;top:0;background:#F8FAF7;text-align:start;font-size:12.5px;font-weight:600;color:var(--muted);padding:10px 16px;border-bottom:1px solid var(--line);white-space:nowrap}
.t td,.t tbody th{padding:12px 16px;border-bottom:1px solid var(--line2);vertical-align:middle;color:var(--text2);text-align:start;font-weight:400}
.t tbody tr:last-child td,.t tbody tr:last-child th{border-bottom:0}
.t tbody tr:hover td,.t tbody tr:hover th{background:#FAFBF9}
.t .end{text-align:end}
.num{font-variant-numeric:tabular-nums}
.person{display:flex;align-items:center;gap:10px}.person b{display:block;font-weight:600;color:var(--text)}
.av{width:34px;height:34px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;flex-shrink:0;background:#E1F1EA;color:#08473D}
.av.r{background:#FDECEA;color:#9B1C12}.av.o{background:#FBEEDC;color:#8A4500}.av.n{background:#EEF0EE;color:#45534F}

.b1,.b2{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:40px;padding:0 16px;border-radius:8px;font-weight:600;font-size:14px;font-family:inherit;text-decoration:none;cursor:pointer;white-space:nowrap}
.b1{border:0;background:var(--primary);color:#fff}.b1:hover{background:var(--primary2);color:#fff}
.b2{border:1px solid var(--input);background:#fff;color:var(--text);font-weight:500}.b2:hover{background:#F8FAF7;color:var(--text)}
.b1.red{background:var(--red)}.b1.red:hover{background:var(--red2)}.b1.green{background:var(--primary)}
.b2.danger{color:var(--red2);border-color:#E9B4AE}
.bs{height:32px;padding:0 12px;font-size:13px}
form.inline{display:inline}

.f{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600;color:var(--text2)}
.f input,.f select,.f textarea,.sel,.inp{height:42px;border:1px solid var(--input);border-radius:8px;padding:0 12px;font-weight:400;font-size:14px;font-family:inherit;color:var(--text);background:#fff;width:100%}
.f textarea{height:auto;min-height:84px;padding:10px 12px;resize:vertical}
.f .help,.help{font-size:12px;font-weight:400;color:var(--muted)}
.sel{width:auto;min-width:160px;height:40px}
.fl{display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--muted)}
.fl input,.fl select{height:40px;border:1px solid var(--input);border-radius:8px;padding:0 10px;font-weight:500;font-size:14px;font-family:inherit;color:var(--text);background:#fff;min-width:150px}
.search{display:flex;align-items:center;gap:8px;height:40px;border:1px solid var(--input);border-radius:8px;padding:0 12px;background:#fff}
.search input{border:0;outline:0;font-weight:400;font-size:14px;font-family:inherit;width:200px;background:transparent}
input:focus-visible,select:focus-visible,textarea:focus-visible{outline:2px solid var(--primary);outline-offset:-1px}

/* Switch (styled checkbox) */
.opt{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:4px 0}
.opt b{display:block;font-size:14px;font-weight:600;color:var(--text)}.opt span{font-size:13px;color:var(--muted)}
.switch{appearance:none;-webkit-appearance:none;width:44px;height:24px;border-radius:999px;background:#C3CCC4;position:relative;cursor:pointer;flex-shrink:0;transition:background .15s}
.switch::after{content:'';position:absolute;top:3px;inset-inline-start:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:inset-inline-start .15s}
.switch:checked{background:var(--primary)}.switch:checked::after{inset-inline-start:23px}

/* Segmented control and tabs */
.segs{display:flex;flex-wrap:wrap;background:#F1F4F0;border-radius:8px;padding:3px;gap:2px}
.segs button,.segs a,.segs label{height:32px;padding:0 12px;border:0;border-radius:6px;background:transparent;font-weight:500;font-size:13px;font-family:inherit;color:#45534F;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}
.segs button:hover,.segs a:hover{background:#E6ECE6}
.segs .on,.segs .on:hover,.segs input:checked+span{background:#fff;box-shadow:0 1px 2px rgba(21,33,30,.12);font-weight:600;color:var(--primary2)}
.segs label{padding:0;position:relative}.segs label span{height:32px;padding:0 12px;border-radius:6px;display:inline-flex;align-items:center}
.segs input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;pointer-events:none}
.segs input:focus-visible+span{outline:2px solid var(--primary);outline-offset:1px}
.tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid var(--line)}
.tab{display:inline-flex;align-items:center;gap:8px;height:42px;padding:0 14px;color:var(--muted);text-decoration:none;font-weight:600;border-bottom:2px solid transparent;margin-bottom:-1px}
.tab.on{color:var(--primary);border-bottom-color:var(--primary)}
.tab .c{min-width:22px;height:20px;padding:0 7px;border-radius:999px;background:#EEF0EE;color:#45534F;font-size:12px;display:inline-flex;align-items:center;justify-content:center}
.tab.on .c{background:var(--tint);color:var(--primary2)}

/* Day chips */
.d{display:inline-flex;align-items:center;justify-content:center;width:28px;height:24px;border-radius:6px;font-size:12px;font-weight:600;margin-inline-end:3px}
.d.on{background:var(--tint);color:var(--primary2)}.d.off{background:#F1F4F0;color:#7C8883}

/* KPI tiles */
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px}
.kpi{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px;display:flex;flex-direction:column;gap:8px;text-decoration:none;color:var(--text)}
a.kpi:hover{border-color:#A9C9BE;color:var(--text)}
.kpi .k{font-size:13px;color:var(--muted);font-weight:500}
.kpi .v{font-size:28px;font-weight:700;letter-spacing:-.02em}
.kpi .v small{font-size:16px;color:var(--muted);font-weight:500}
.kpi .x{font-size:12px;color:var(--muted)}.kpi .go{font-size:12px;color:var(--primary);font-weight:600}
.kpi.alarm{border-color:#E9B4AE}
.meter{height:6px;border-radius:999px;background:var(--tint)}.meter div{height:6px;border-radius:999px;background:var(--green)}

.alertbar{display:flex;flex-wrap:wrap;align-items:center;gap:12px 16px;background:#FDECEA;border:1px solid #E9B4AE;border-radius:12px;padding:14px 18px;color:#7A1A10}
.alertbar .txt{flex:1 1 320px}
.notice{display:flex;flex-wrap:wrap;align-items:center;gap:12px 16px;background:#EAF3EF;border:1px solid #BCD8CD;border-radius:12px;padding:14px 18px;color:#08473D}
.notice .txt{flex:1 1 320px}

.flash{padding:12px 16px;border-radius:10px;font-weight:500}
.flash.ok{background:#E1F1EA;color:#08473D}.flash.err{background:#FDECEA;color:#9B1C12}

.feed .item{display:flex;gap:12px;padding:10px 0;border-top:1px solid var(--line2)}
.feed .time{font-size:12px;color:var(--muted);width:44px;flex-shrink:0;padding-top:2px}
.feed .what{font-size:14px;line-height:1.45}

.legend{display:flex;flex-wrap:wrap;gap:14px;font-size:12px;color:var(--text2)}
.legend span{display:flex;align-items:center;gap:6px}
.legend i{width:10px;height:10px;border-radius:50%;display:inline-block}

.map{width:100%;height:360px;border-radius:10px;background:#EDF1EC;z-index:0;direction:ltr}
.map.tall{height:520px}

.gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
.shot{background:#fff;border:1px solid var(--line);border-radius:14px;overflow:hidden;display:flex;flex-direction:column}
.shot img,.shot .none{width:100%;aspect-ratio:4/3;object-fit:cover;display:block;background:#F1F4F0}
.shot .none{display:flex;align-items:center;justify-content:center;color:var(--red2);font-weight:600;background:#FDF1EF}
.shot .meta{padding:10px 12px;display:flex;flex-direction:column;gap:6px}
.shot .meta b{font-size:14px}
.shot .tags{display:flex;flex-wrap:wrap;gap:6px}

.empty{display:flex;flex-direction:column;align-items:center;text-align:center;gap:16px;padding:48px 24px}
.empty h2{margin:0;font-size:20px}.empty p{margin:0;max-width:460px;color:var(--muted);line-height:1.55}
.check{width:100%;max-width:460px;border:1px solid var(--line);border-radius:12px;padding:14px 16px;display:flex;flex-direction:column;gap:10px;text-align:start}
.check .step{display:flex;align-items:center;gap:10px}
.check .dot{width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}
.check .done{background:var(--tint);color:var(--primary2)}.check .next{background:var(--primary);color:#fff}
.check .step span:nth-child(2){flex:1;font-weight:600}

.pagination{padding:14px 18px}
ul.pagination{display:flex;gap:6px;list-style:none;margin:0;flex-wrap:wrap}
ul.pagination li>*{display:inline-flex;min-width:34px;height:34px;align-items:center;justify-content:center;padding:0 10px;border:1px solid var(--input);border-radius:8px;background:#fff;text-decoration:none;color:var(--text2)}
ul.pagination li.active>*{background:var(--primary);border-color:var(--primary);color:#fff}
ul.pagination li.disabled>*{color:#7C8883}

@keyframes pulse{0%{box-shadow:0 0 0 0 rgba(11,107,92,.45)}100%{box-shadow:0 0 0 8px rgba(11,107,92,0)}}
.live{width:8px;height:8px;border-radius:50%;background:var(--green);animation:pulse 1.6s infinite;display:inline-block}
@media (prefers-reduced-motion: reduce){.live{animation:none}}

@media (max-width: 900px){
  .shell{flex-direction:column}
  .side{width:100%;height:auto;position:static;flex-direction:row;align-items:center;gap:6px;padding:10px 12px;overflow-x:auto;border-inline-end:0;border-bottom:1px solid var(--line)}
  .brand{padding:0 6px 0 0}.brand small,.brand b{display:none}
  .menu{flex-direction:row;gap:2px}.menu .label{display:none}
  .menu a{white-space:nowrap;min-height:38px}
  .menu a.on,[dir=rtl] .menu a.on{box-shadow:inset 0 -3px 0 var(--primary)}
  .me{margin:0;border:0;padding:0;flex-direction:row}.me .who{display:none}.me .row{flex-wrap:nowrap}
  .me button,.me a.lang{white-space:nowrap;padding:0 10px}
  .main{padding:20px 16px 32px}
}
</style>
