/* Sélecteur de dossier cliquable : <input data-folder-picker> + bouton .hc-browse */
(function () {
  var modalEl, state = { target: null, path: '' }, csrf = '';
  function build() {
    if (modalEl) return;
    var d = document.createElement('div');
    d.innerHTML = '<div class="modal fade" id="hcFolderModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">' +
      '<div class="modal-header"><h5 class="modal-title"><i class="bi bi-folder2-open me-2"></i>Choisir un dossier</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>' +
      '<div class="modal-body"><div class="d-flex gap-1 mb-2"><button type="button" class="btn btn-sm btn-outline-secondary" id="hcUp"><i class="bi bi-arrow-up"></i></button>' +
      '<button type="button" class="btn btn-sm btn-outline-secondary" id="hcHome"><i class="bi bi-house"></i></button><div id="hcRoots" class="d-flex gap-1"></div>' +
      '<input class="form-control form-control-sm" id="hcCur" readonly></div><div class="list-group" id="hcList"></div>' +
      '<div class="input-group input-group-sm mt-2"><input class="form-control" id="hcNew" placeholder="Nouveau dossier…"><button type="button" class="btn btn-outline-primary" id="hcMk">Créer</button></div></div>' +
      '<div class="modal-footer"><span id="hcWarn" class="text-danger small me-auto"></span><button type="button" class="btn btn-hc-primary" id="hcOk"><i class="bi bi-check2 me-1"></i>Sélectionner ce dossier</button></div></div></div></div>';
    document.body.appendChild(d.firstChild); modalEl = document.getElementById('hcFolderModal');
    document.getElementById('hcUp').onclick = function () { if (state.parent) load(state.parent); };
    document.getElementById('hcHome').onclick = function () { load(state.home); };
    document.getElementById('hcMk').onclick = mk;
    document.getElementById('hcOk').onclick = function () {
      if (!state.writable) return;
      state.target.value = state.path; state.target.dispatchEvent(new Event('change'));
      bootstrap.Modal.getInstance(modalEl).hide();
    };
  }
  function render(r) {
    if (r.error) { document.getElementById('hcWarn').textContent = r.error; return; }
    state.path = r.path; state.parent = r.parent; state.home = r.home; state.writable = r.writable;
    document.getElementById('hcCur').value = r.path;
    document.getElementById('hcWarn').textContent = r.writable ? '' : "Ce dossier n'est pas accessible en écriture.";
    document.getElementById('hcOk').disabled = !r.writable;
    var roots = document.getElementById('hcRoots'); roots.innerHTML = '';
    if (r.roots.length > 1) r.roots.forEach(function (x) { var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm btn-outline-secondary'; b.textContent = x; b.onclick = function () { load(x); }; roots.appendChild(b); });
    var l = document.getElementById('hcList'); l.innerHTML = '';
    if (!r.dirs.length) l.innerHTML = '<div class="text-muted small p-2">Aucun sous-dossier</div>';
    r.dirs.forEach(function (x) {
      var a = document.createElement('button'); a.type = 'button'; a.className = 'list-group-item list-group-item-action py-1';
      a.innerHTML = '<i class="bi bi-folder-fill text-warning me-2"></i>'; a.appendChild(document.createTextNode(x.name));
      a.onclick = function () { load(x.path); }; l.appendChild(a);
    });
  }
  function load(p) { fetch(window.HC_BASE + '/api/dirbrowser.php?path=' + encodeURIComponent(p || '')).then(function (r) { return r.json(); }).then(render); }
  function mk() {
    var n = document.getElementById('hcNew').value; if (!n) return;
    var f = new FormData(); f.append('csrf_token', window.HC_CSRF); f.append('path', state.path); f.append('name', n);
    fetch(window.HC_BASE + '/api/dirbrowser.php', { method: 'POST', body: f }).then(function (r) { return r.json(); }).then(function (r) { document.getElementById('hcNew').value = ''; render(r); });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.hc-browse'); if (!b) return;
    build(); state.target = document.getElementById(b.dataset.target);
    load(state.target.value); new bootstrap.Modal(modalEl).show();
  });
})();
