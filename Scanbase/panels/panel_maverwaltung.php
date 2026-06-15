<?php
// panels/panel_maverwaltung.php
// Nur für Superadmin
if ($_SESSION['user_role'] !== 'superadmin') return;
?>
<div class="panel" id="panel-maverwaltung">
<div class="page-title">Mitarbeiter-Verwaltung</div>
<div class="page-sub">Mitarbeiter suchen, bearbeiten oder neu anlegen</div>

<div style="display:flex;gap:6px;margin:0 0 20px;flex-wrap:wrap">
    <button class="ma-tab-btn active" data-mtab="search" style="padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--primary);color:#fff;transition:all .2s">Suchen</button>
    <button class="ma-tab-btn" data-mtab="all" style="padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Alle anzeigen</button>
    <button class="ma-tab-btn" data-mtab="new" style="padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Neu anlegen</button>
</div>

<div id="ma-tab-search">
    <div class="search-wrap"><input type="text" class="search-input" id="maSearchInput" placeholder="Name oder Personalnummer suchen..."><div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div></div>
    <div id="maSearchResults"></div>
</div>

<div id="ma-tab-all" style="display:none">
    <div id="maAllList"><div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Lade Mitarbeiter...</div></div>
</div>

<div id="ma-tab-new" style="display:none">
    <div class="card" style="max-width:600px">
        <div class="card-h"><h3>Neuen Mitarbeiter anlegen</h3></div>
        <div class="card-b">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:0 0 12px">
                <div><label style="font-size:12px;font-weight:600;color:var(--text-sec);display:block;margin:0 0 6px">Vorname</label><input type="text" class="search-input" id="maNewVorname" placeholder="Vorname" style="margin:0"></div>
                <div><label style="font-size:12px;font-weight:600;color:var(--text-sec);display:block;margin:0 0 6px">Nachname</label><input type="text" class="search-input" id="maNewNachname" placeholder="Nachname" style="margin:0"></div>
            </div>
            <div style="margin:0 0 16px"><label style="font-size:12px;font-weight:600;color:var(--text-sec);display:block;margin:0 0 6px">Personalnummer</label><input type="text" class="search-input" id="maNewPnr" placeholder="z.B. 123456" style="margin:0"></div>
            <button id="btnMaCreate" style="padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:8px;cursor:pointer;background:var(--green);color:#fff;width:100%">Mitarbeiter anlegen</button>
            <div id="maNewAlert" style="display:none;margin:10px 0 0;padding:10px 14px;border-radius:6px;font-size:13px;font-weight:600"></div>
        </div>
    </div>
</div>
</div>
