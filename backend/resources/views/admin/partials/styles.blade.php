<style>
:root{--bg:#F3F5F8;--card:#fff;--line:#E3E7EE;--line2:#EEF1F5;--text:#0F172A;--text2:#334155;--muted:#5B6474;--primary:#2563EB;--primary2:#1D4ED8;--navy:#0F1B33;--input:#D5DBE5;--red:#DC2626;--red2:#B42318;--green:#16A34A;--orange:#9A4A00}
*{box-sizing:border-box}
body{margin:0;font-family:Inter,'IBM Plex Sans Arabic',system-ui,sans-serif;color:var(--text);background:var(--bg);font-size:14px}
[dir=rtl] body,[dir=rtl] input,[dir=rtl] select,[dir=rtl] textarea,[dir=rtl] button{font-family:'IBM Plex Sans Arabic',Inter,system-ui,sans-serif}
a{color:var(--primary)}a:hover{color:var(--primary2)}
.shell{display:flex;min-height:100vh}
.main{flex:1;min-width:0;padding:28px 32px 40px;display:flex;flex-direction:column;gap:20px}

/* Sidebar */
.side{width:248px;flex-shrink:0;background:var(--navy);color:#C4CCDA;padding:20px 14px;display:flex;flex-direction:column;gap:24px;position:sticky;top:0;height:100vh;overflow-y:auto}
.brand{display:flex;align-items:center;gap:10px;padding:4px 8px}
.brand .logo{width:34px;height:34px;border-radius:9px;background:var(--primary);display:flex;align-items:center;justify-content:center}
.brand b{display:block;color:#fff;font-size:17px;letter-spacing:-.01em}.brand small{font-size:12px;color:#93A0B8}
.menu{display:flex;flex-direction:column;gap:2px;flex-grow:1}
.menu .label{font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#93A0B8;padding:0 10px 8px}
.menu a{display:flex;align-items:center;gap:12px;height:42px;padding:0 12px;border-radius:8px;color:#C4CCDA;text-decoration:none;font-weight:500}
.menu a:hover{background:#18264A;color:#fff}
.menu a.on{background:var(--primary);color:#fff;font-weight:600}
.menu a span{flex-grow:1}
.count{min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:var(--red);color:#fff;font-size:12px;font-weight:700;display:inline-flex;align-items:center;justify-content:center}
.me{border-top:1px solid #22314F;padding:16px 6px 0;display:flex;flex-direction:column;gap:12px}
.me .who{display:flex;align-items:center;gap:10px}
.me .av{background:#2B3A5C;color:#fff}
.me b{display:block;color:#fff;font-size:14px}.me small{font-size:12px;color:#93A0B8}
.me .row{display:flex;gap:8px}
.me button,.me a.lang{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;height:38px;border-radius:8px;border:1px solid #2B3A5C;background:transparent;color:#E2E8F0;font-size:13px;font-weight:500;cursor:pointer;text-decoration:none}
.me button:hover,.me a.lang:hover{background:#18264A;color:#fff}

/* Page header */
.ph{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px}
.ph .eyebrow{font-size:13px;font-weight:600;color:var(--primary);letter-spacing:.02em}
.ph h1{margin:0;font-size:28px;line-height:1.2;font-weight:700;letter-spacing:-.02em}
.ph .sub{font-size:13px;color:var(--muted)}
.ph .tools{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.crumb{font-size:13px;color:var(--muted)}.crumb a{text-decoration:none}

/* Building blocks */
.card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:22px 24px;display:flex;flex-direction:column;gap:18px;min-width:0}
.card h2{margin:0;font-size:16px;font-weight:600}
.card .hint{font-size:13px;color:var(--muted);font-weight:400}
.panel{background:var(--card);border:1px solid var(--line);border-radius:12px;display:flex;flex-direction:column;min-width:0}
.panel .bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;padding:16px 18px}
.panel .bar h2{margin:0;font-size:16px;font-weight:600}
.scroll{overflow-x:auto;border-top:1px solid var(--line)}
.sub{font-size:12px;color:var(--muted)}
.muted{color:var(--muted)}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px 18px}
.cols{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start}
.cols>.wide{flex:3 1 520px;min-width:0}.cols>.narrow{flex:2 1 340px;min-width:0}

.pill{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font-size:12.5px;font-weight:600;white-space:nowrap}
.pill i{width:6px;height:6px;border-radius:50%;background:currentColor}
.g{background:#E7F6EC;color:#166534}.o{background:#FFF1E0;color:#9A4A00}.r{background:#FDECEC;color:#B42318}.n{background:#EEF0F3;color:#475467}.bl{background:#E8EEFC;color:#1D4ED8}
.s{background:#fff;color:#475467;box-shadow:inset 0 0 0 1px #C9D0DB}

.t{width:100%;border-collapse:separate;border-spacing:0;font-size:14px}
.t thead th{position:sticky;top:0;background:#F8FAFC;text-align:start;font-size:12px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.04em;padding:10px 16px;border-bottom:1px solid var(--line);white-space:nowrap}
.t td,.t tbody th{padding:11px 16px;border-bottom:1px solid var(--line2);vertical-align:middle;color:var(--text2);text-align:start;font-weight:400}
.t tbody tr:last-child td,.t tbody tr:last-child th{border-bottom:0}
.t tbody tr:hover td,.t tbody tr:hover th{background:#F8FAFF}
.t .end{text-align:end}
.num{font-variant-numeric:tabular-nums}
.person{display:flex;align-items:center;gap:10px}.person b{display:block;font-weight:600;color:var(--text)}
.av{width:34px;height:34px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;flex-shrink:0;background:#E8EEFC;color:#1D4ED8}
.av.r{background:#FDECEC;color:#B42318}.av.n{background:#EEF0F3;color:#475467}

.b1,.b2{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:40px;padding:0 16px;border-radius:8px;font-weight:600;font-size:14px;font-family:inherit;text-decoration:none;cursor:pointer;white-space:nowrap}
.b1{border:0;background:var(--primary);color:#fff}.b1:hover{background:var(--primary2);color:#fff}
.b2{border:1px solid var(--input);background:#fff;color:#1E293B;font-weight:500}.b2:hover{background:#F8FAFC;color:#1E293B}
.b1.red{background:var(--red)}.b1.green{background:#15803D}
.b2.danger{color:var(--red2);border-color:#F5C2C0}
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
.switch{appearance:none;-webkit-appearance:none;width:44px;height:24px;border-radius:999px;background:#CBD5E1;position:relative;cursor:pointer;flex-shrink:0;transition:background .15s}
.switch::after{content:'';position:absolute;top:3px;inset-inline-start:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:inset-inline-start .15s}
.switch:checked{background:var(--primary)}.switch:checked::after{inset-inline-start:23px}

/* Segmented control and tabs */
.segs{display:flex;flex-wrap:wrap;background:#F1F4F8;border-radius:8px;padding:3px;gap:2px}
.segs button,.segs a,.segs label{height:32px;padding:0 12px;border:0;border-radius:6px;background:transparent;font-weight:500;font-size:13px;font-family:inherit;color:#475467;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}
.segs .on,.segs input:checked+span{background:#fff;box-shadow:0 1px 2px rgba(15,23,42,.08);font-weight:600;color:var(--text)}
.segs label{padding:0}.segs label span{height:32px;padding:0 12px;border-radius:6px;display:inline-flex;align-items:center}
.segs input{position:absolute;opacity:0;pointer-events:none}
.tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid var(--line)}
.tab{display:inline-flex;align-items:center;gap:8px;height:42px;padding:0 14px;color:var(--muted);text-decoration:none;font-weight:600;border-bottom:2px solid transparent;margin-bottom:-1px}
.tab.on{color:var(--primary);border-bottom-color:var(--primary)}
.tab .c{min-width:22px;height:20px;padding:0 7px;border-radius:999px;background:#EEF0F3;color:#475467;font-size:12px;display:inline-flex;align-items:center;justify-content:center}
.tab.on .c{background:#E8EEFC;color:var(--primary2)}

/* Day chips */
.d{display:inline-flex;align-items:center;justify-content:center;width:28px;height:24px;border-radius:6px;font-size:12px;font-weight:600;margin-inline-end:3px}
.d.on{background:#E8EEFC;color:#1D4ED8}.d.off{background:#F1F4F8;color:#98A2B3}

/* KPI tiles */
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px}
.kpi{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px;display:flex;flex-direction:column;gap:8px;text-decoration:none;color:var(--text)}
a.kpi:hover{border-color:#BFD0F5;color:var(--text)}
.kpi .k{font-size:13px;color:var(--muted);font-weight:500}
.kpi .v{font-size:28px;font-weight:700;letter-spacing:-.02em}
.kpi .v small{font-size:16px;color:var(--muted);font-weight:500}
.kpi .x{font-size:12px;color:var(--muted)}.kpi .go{font-size:12px;color:var(--primary);font-weight:600}
.kpi.alarm{border-color:#F5C2C0}
.meter{height:6px;border-radius:999px;background:#E7F6EC}.meter div{height:6px;border-radius:999px;background:var(--green)}

.alertbar{display:flex;flex-wrap:wrap;align-items:center;gap:12px 16px;background:#FEF2F2;border:1px solid #F5C2C0;border-radius:12px;padding:14px 18px;color:#7F1D1D}
.alertbar .txt{flex:1 1 320px}
.notice{display:flex;flex-wrap:wrap;align-items:center;gap:12px 16px;background:#EFF4FF;border:1px solid #C7D7FB;border-radius:12px;padding:14px 18px;color:#1E3A8A}
.notice .txt{flex:1 1 320px}

.flash{padding:12px 16px;border-radius:10px;font-weight:500}
.flash.ok{background:#E7F6EC;color:#166534}.flash.err{background:#FDECEC;color:#B42318}

.feed .item{display:flex;gap:12px;padding:10px 0;border-top:1px solid var(--line2)}
.feed .time{font-size:12px;color:var(--muted);width:44px;flex-shrink:0;padding-top:2px}
.feed .what{font-size:14px;line-height:1.45}

.legend{display:flex;flex-wrap:wrap;gap:14px;font-size:12px;color:var(--text2)}
.legend span{display:flex;align-items:center;gap:6px}
.legend i{width:10px;height:10px;border-radius:50%;display:inline-block}

.map{width:100%;height:320px;border-radius:10px;background:#F2EFE9;z-index:0;direction:ltr}
.map.tall{height:520px}

.gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
.shot{background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden;display:flex;flex-direction:column}
.shot img,.shot .none{width:100%;aspect-ratio:4/3;object-fit:cover;display:block;background:#F1F4F8}
.shot .none{display:flex;align-items:center;justify-content:center;color:var(--red2);font-weight:600;background:#FDF3F2}
.shot .meta{padding:10px 12px;display:flex;flex-direction:column;gap:6px}
.shot .meta b{font-size:14px}
.shot .tags{display:flex;flex-wrap:wrap;gap:6px}

.empty{display:flex;flex-direction:column;align-items:center;text-align:center;gap:16px;padding:48px 24px}
.empty h2{margin:0;font-size:20px}.empty p{margin:0;max-width:460px;color:var(--muted);line-height:1.55}
.check{width:100%;max-width:460px;border:1px solid var(--line);border-radius:12px;padding:14px 16px;display:flex;flex-direction:column;gap:10px;text-align:start}
.check .step{display:flex;align-items:center;gap:10px}
.check .dot{width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}
.check .done{background:#E7F6EC;color:#166534}.check .next{background:var(--primary);color:#fff}
.check .step span:nth-child(2){flex:1;font-weight:600}

.pagination{padding:14px 18px}
ul.pagination{display:flex;gap:6px;list-style:none;margin:0;flex-wrap:wrap}
ul.pagination li>*{display:inline-flex;min-width:34px;height:34px;align-items:center;justify-content:center;padding:0 10px;border:1px solid var(--input);border-radius:8px;background:#fff;text-decoration:none;color:var(--text2)}
ul.pagination li.active>*{background:var(--primary);border-color:var(--primary);color:#fff}
ul.pagination li.disabled>*{color:#98A2B3}

@keyframes pulse{0%{box-shadow:0 0 0 0 rgba(22,163,74,.5)}100%{box-shadow:0 0 0 8px rgba(22,163,74,0)}}
.live{width:8px;height:8px;border-radius:50%;background:var(--green);animation:pulse 1.6s infinite;display:inline-block}

@media (max-width: 900px){
  .shell{flex-direction:column}
  .side{width:100%;height:auto;position:static}
  .main{padding:20px 16px 32px}
}
</style>
