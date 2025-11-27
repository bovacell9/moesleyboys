// Simple client-side validation for forms
document.addEventListener('DOMContentLoaded', function(){
  var regForm = document.querySelector('form[action="register.php"]');
  if(regForm){
    regForm.addEventListener('submit', function(e){
      var pw = regForm.querySelector('input[name="password"]').value || '';
      var cf = regForm.querySelector('input[name="confirm"]').value || '';
      if(pw.length < 6){ alert('Password minimal 6 karakter'); e.preventDefault(); }
      if(pw !== cf){ alert('Konfirmasi password tidak cocok'); e.preventDefault(); }
    });
  }

  var checkoutForm = document.querySelector('form[action="checkout.php"], form[action="upload_proof.php"]');
  if(checkoutForm && checkoutForm.getAttribute('action') === 'checkout.php'){
    // not used because index posts to checkout.php directly via POST from checkbox form
  }

  // on checkout page, ensure method selected before submit
  var upForm = document.querySelector('form[action="upload_proof.php"]');
  if(upForm){
    upForm.addEventListener('submit', function(e){
      var method = upForm.querySelector('input[name="method"]');
      if(method){
        var ok = false; var radios = upForm.querySelectorAll('input[name="method"]');
        radios.forEach(function(r){ if(r.checked) ok = true; });
        if(!ok){ alert('Pilih metode pembayaran'); e.preventDefault(); }
      }
      var file = upForm.querySelector('input[type="file"][name="proof"]');
      if(file && file.files.length === 0){ alert('Unggah bukti pembayaran'); e.preventDefault(); }
    });
  }
});

// Ensure admin sidebar presence is reflected on the document (no toggle)
document.addEventListener('DOMContentLoaded', function(){
  try{
    var sidebar = document.querySelector('.left-sidebar');
    if(sidebar){
      document.documentElement.classList.add('has-left-sidebar');
      document.body.classList.add('has-left-sidebar');
    }
  }catch(e){ }
});

// header search clear button behavior removed (button no longer present)

// Add ripple / click effect to sidebar items
document.addEventListener('DOMContentLoaded', function(){
  try{
    var items = document.querySelectorAll('.left-sidebar .sidebar-item');
    items.forEach(function(it){
      it.addEventListener('mousedown', function(ev){
        // create ripple element
        var rect = it.getBoundingClientRect();
        var ripple = document.createElement('span');
        ripple.className = 'ripple';
        // position centered at click
        var x = ev.clientX - rect.left - 5; // half of initial size
        var y = ev.clientY - rect.top - 5;
        ripple.style.left = x + 'px';
        ripple.style.top = y + 'px';
        it.appendChild(ripple);
        // trigger animation
        requestAnimationFrame(function(){ ripple.classList.add('animate'); });
        // add pressed class briefly
        it.classList.add('clicked');
        setTimeout(function(){ it.classList.remove('clicked'); }, 220);
        // cleanup ripple after animation
        setTimeout(function(){ try{ ripple.remove(); }catch(e){} }, 700);
      });
    });
  }catch(e){ /* ignore */ }
});

// Sidebar collapse toggle + auto-collapse on small screens
document.addEventListener('DOMContentLoaded', function(){
  try{
    var toggle = document.querySelector('.left-sidebar .sidebar-toggle');
    var root = document.documentElement;
    var body = document.body;
    var COLLAPSED_KEY = 'pi_sidebar_collapsed_v1';
    function setCollapsed(v, persist){
      if(v){ root.classList.add('sidebar-collapsed'); body.classList.add('sidebar-collapsed'); toggle.setAttribute('aria-pressed','true'); }
      else { root.classList.remove('sidebar-collapsed'); body.classList.remove('sidebar-collapsed'); toggle.setAttribute('aria-pressed','false'); }
      if(persist) localStorage.setItem(COLLAPSED_KEY, v ? '1' : '0');
    }
    if(toggle){
      toggle.addEventListener('click', function(){ var cur = root.classList.contains('sidebar-collapsed'); setCollapsed(!cur, true); });
      // initialize from localStorage or auto-collapse on small screens
      var stored = localStorage.getItem(COLLAPSED_KEY);
      if(stored === null){
        // auto-collapse if narrow
        if(window.innerWidth <= 760) setCollapsed(true, false);
      } else {
        setCollapsed(stored === '1', false);
      }
      // also listen to resize to auto-collapse when resizing smaller
      window.addEventListener('resize', function(){ if(window.innerWidth <= 520 && !root.classList.contains('sidebar-collapsed')) setCollapsed(true, false); });
    }
  }catch(e){}
});

// Note: image preview rendering is centralized in setupImageAdds() below.

// Helper: insert a File into an existing file input at a specific index
function insertFileAtIndex(input, file, index){
  try{
    var current = Array.prototype.slice.call(input.files || []);
    var dt = new DataTransfer();
    // clamp index
    if(index < 0) index = 0;
    if(index > current.length) index = current.length;
    for(var i=0;i<index;i++) dt.items.add(current[i]);
    dt.items.add(file);
    for(var j=index;j<current.length;j++) dt.items.add(current[j]);
    input.files = dt.files;
    // trigger change so other listeners refresh previews
    var ev = new Event('change', { bubbles: true });
    input.dispatchEvent(ev);
    return true;
  }catch(e){ console.error('insertFileAtIndex error', e); return false; }
}

// Setup image previews + add/remove buttons for an input and container
// Usage: setupImageAdds('input[name="images[]"]', '#imagePreviews')
function setupImageAdds(inputSelector, containerSelector){
  try{
    var inputs = document.querySelectorAll(inputSelector);
    Array.prototype.slice.call(inputs).forEach(function(inp){
      var container = document.querySelector(containerSelector) || (inp.form && inp.form.querySelector(containerSelector));
      if(!container) return;

      var appendPending = false;
      var prevFilesSnapshot = [];
      // helper: mark an existing image id as removed by adding a hidden input to the form
      function markExistingRemoved(id){
        try{
          if(!id) return;
          var holder = container.querySelector('.removed-existing-inputs');
          if(!holder){ holder = document.createElement('div'); holder.className = 'removed-existing-inputs'; holder.style.display='none'; container.appendChild(holder); }
          var inp = document.createElement('input'); inp.type='hidden'; inp.name='removed_existing[]'; inp.value = id; holder.appendChild(inp);
        }catch(e){ console.error('markExistingRemoved', e); }
      }
      // expose globally so cropper can mark existing images for removal before inserting replacements
      try{ window.markExistingRemoved = markExistingRemoved; }catch(e){}
          // small in-page debug emitter (if panel exists)
          function emitDebug(msg){
            try{
              var panel = document.getElementById('uploadDebugPanel');
              if(panel){ var line = document.createElement('div'); line.textContent = '['+new Date().toLocaleTimeString()+'] ' + msg; panel.appendChild(line); panel.scrollTop = panel.scrollHeight; }
            }catch(e){ }
          }
          // expose for manual use
          try{ window.emitUploadDebug = emitDebug; }catch(e){}

      function render(){
        // find the previews-list and add-buttons containers (allow both old and new structure)
        var previewsList = container.querySelector('.previews-list') || container;
        var addButtons = container.querySelector('.add-buttons') || container;

        // clear only generated previews (keep server-rendered existing previews intact)
        Array.prototype.slice.call(previewsList.querySelectorAll('.preview-item')).forEach(function(n){ if(n.getAttribute('data-existing') !== '1'){ n.parentNode.removeChild(n); } });

        var files = Array.prototype.slice.call(inp.files || []);
        files.forEach(function(f, idx){
          if(!f.type || !f.type.match('image.*')) return;
          var url = URL.createObjectURL(f);
          var wrap = document.createElement('div'); wrap.className = 'preview-item'; wrap.style.width='120px'; wrap.style.marginRight='8px'; wrap.style.marginBottom='8px'; wrap.style.position='relative';
          // mark this preview as generated from input.files
          wrap.setAttribute('data-generated', '1');
          var img = document.createElement('img'); img.src = url; img.style.width='100%'; img.style.height='80px'; img.style.objectFit='cover'; img.style.borderRadius='6px'; img.onload = function(){ URL.revokeObjectURL(url); };
          wrap.appendChild(img);
          var lbl = document.createElement('div'); lbl.textContent = f.name || ''; lbl.style.fontSize='12px'; lbl.style.marginTop='6px'; lbl.style.overflow='hidden'; lbl.style.textOverflow='ellipsis'; lbl.style.whiteSpace='nowrap'; wrap.appendChild(lbl);

          var rm = document.createElement('button'); rm.type='button'; rm.className='preview-remove'; rm.innerHTML='✖'; rm.title='Hapus'; rm.style.position='absolute'; rm.style.left='6px'; rm.style.top='6px'; rm.style.width='26px'; rm.style.height='26px'; rm.style.border='none'; rm.style.borderRadius='6px'; rm.style.background='rgba(255,255,255,0.9)'; rm.style.cursor='pointer'; rm.addEventListener('click', function(ev){ ev.stopPropagation(); try{ var cur = Array.prototype.slice.call(inp.files || []); cur.splice(idx,1); var dt = new DataTransfer(); cur.forEach(function(cf){ dt.items.add(cf); }); inp.files = dt.files; }catch(e){ console.warn('remove error', e); } render(); });
          wrap.appendChild(rm);
          // View / Crop button below the thumbnail
          var viewBtn = document.createElement('button'); viewBtn.type='button'; viewBtn.className='preview-view'; viewBtn.textContent='View / Crop'; viewBtn.title='Lihat / Crop'; viewBtn.style.display='block'; viewBtn.style.marginTop='8px'; viewBtn.style.width='100%'; viewBtn.style.boxSizing='border-box';
          viewBtn.addEventListener('click', function(ev){ ev.stopPropagation(); try{ try{ emitDebug && emitDebug('view-click generated idx='+idx); }catch(e){} if(window.openCropper && typeof window.openCropper === 'function'){ console.debug('calling openCropper for idx', idx); window.openCropper(inp, idx); } else { console.warn('openCropper not available'); alert('Fungsi crop belum tersedia.'); } }catch(e){ console.error('openCropper error', e); } });
          wrap.appendChild(viewBtn);
          previewsList.appendChild(wrap);
        });

        // Use event delegation on previewsList so handlers are reliable for server-rendered and generated items
        if(previewsList && previewsList.getAttribute('data-delegation') !== '1'){
          previewsList.setAttribute('data-delegation','1');
          previewsList.addEventListener('click', function(ev){
            var target = ev.target;
            // find the closest preview-item wrapper
            var item = target.closest && target.closest('.preview-item');
            if(!item) return;
            // REMOVE button
            if(target.classList.contains('preview-remove')){
              ev.stopPropagation();
              try{
                // existing server image
                if(item.getAttribute('data-existing') === '1'){
                  var id = item.getAttribute('data-image-id');
                  if(id){ markExistingRemoved(id); }
                  item.parentNode && item.parentNode.removeChild(item);
                } else {
                  // generated image - compute its index among generated previews and remove corresponding file from input.files
                  var genNodes = Array.prototype.slice.call(previewsList.querySelectorAll('.preview-item[data-generated="1"]'));
                  var pos = genNodes.indexOf(item);
                  if(pos >= 0){
                    try{
                      var cur = Array.prototype.slice.call(inp.files || []);
                      cur.splice(pos, 1);
                      var dt = new DataTransfer(); cur.forEach(function(cf){ dt.items.add(cf); }); inp.files = dt.files;
                    }catch(remErr){ console.warn('remove generated file error', remErr); }
                  }
                  item.parentNode && item.parentNode.removeChild(item);
                }
              }catch(e){ console.warn('delegated remove error', e); }
              // re-render to sync UI and add button
              render();
              return;
            }

            // VIEW / CROP button
            if(target.classList.contains('preview-view')){
              ev.stopPropagation();
              try{
                // emit debug
                try{ emitDebug && emitDebug('view-click on item data-existing=' + item.getAttribute('data-existing')); }catch(e){}
                if(item.getAttribute('data-existing') === '1'){
                  var filename = item.getAttribute('data-filename');
                  var id = item.getAttribute('data-image-id');
                  // compute insert index as position among all preview-item elements
                  var children = Array.prototype.slice.call(previewsList.querySelectorAll('.preview-item'));
                  var insertIndex = children.indexOf(item);
                  if(typeof window.openCropperExisting === 'function'){
                    window.openCropperExisting(inp, id, filename, insertIndex);
                  } else { console.warn('openCropperExisting not available'); alert('Fungsi crop belum tersedia.'); }
                } else {
                  // generated file: find its index among generated previews
                  var genNodes2 = Array.prototype.slice.call(previewsList.querySelectorAll('.preview-item[data-generated="1"]'));
                  var pos2 = genNodes2.indexOf(item);
                  if(pos2 >= 0){
                    if(window.openCropper && typeof window.openCropper === 'function'){
                      window.openCropper(inp, pos2);
                    } else { console.warn('openCropper not available'); alert('Fungsi crop belum tersedia.'); }
                  }
                }
              }catch(e){ console.error('delegated view error', e); }
              return;
            }
          });
        }

        // create add buttons according to data-add-count on container (default 1)
        var count = parseInt(container.getAttribute('data-add-count') || '1', 10) || 1;
        // if container has data-add-mode="sliding", show single button that stays at right
        var sliding = container.getAttribute('data-add-mode') === 'sliding';
        if(sliding) count = 1;

        // ensure addButtons (or previewsList for sliding mode) has the requested add-wrap(s)
        var existing = Array.prototype.slice.call(addButtons.querySelectorAll('.add-wrap'));
        // if sliding, we want a single add-wrap that sits after previews (in previewsList)
        var targetIsPreviews = sliding;
        var maxCount = parseInt(container.getAttribute('data-add-max') || '5', 10) || 5;
        // count both existing (server-rendered) and generated previews
        var currentCount = previewsList.querySelectorAll('.preview-item') ? previewsList.querySelectorAll('.preview-item').length : 0;
        if(targetIsPreviews){
          // remove any existing add-wraps inside addButtons (not used in sliding)
          Array.prototype.slice.call(addButtons.querySelectorAll('.add-wrap')).forEach(function(n){ n.parentNode.removeChild(n); });
          // ensure only one add-wrap exists inside previewsList when below maxCount
          var existsInPreviews = previewsList.querySelector('.add-wrap');
          if(currentCount < maxCount){
            if(!existsInPreviews){
              var addWrap = document.createElement('div'); addWrap.className='add-wrap';
              var btn = document.createElement('button'); btn.type='button'; btn.className = 'add-button'; btn.textContent='+'; btn.title='Tambah foto';
              btn.addEventListener('click', function(){ prevFilesSnapshot = Array.prototype.slice.call(inp.files || []); appendPending = true; console.debug('[setupImageAdds] add-click (sliding) prevFiles=', prevFilesSnapshot.length); try{ emitDebug('add-click prevFiles='+prevFilesSnapshot.length); }catch(e){} inp.click(); });
              addWrap.appendChild(btn);
              // append to previewsList so it appears after previews (rightmost)
              previewsList.appendChild(addWrap);
            } else {
              // ensure existing addWrap is at the end (move it)
              previewsList.appendChild(existsInPreviews);
            }
          } else {
            // reached max, remove addWrap if present
            if(existsInPreviews) existsInPreviews.parentNode.removeChild(existsInPreviews);
          }
        } else {
          if(existing.length < count){
            for(var k=existing.length;k<count;k++){
              var addWrap = document.createElement('div'); addWrap.className='add-wrap';
              var btn = document.createElement('button'); btn.type='button'; btn.className = 'add-button'; btn.textContent='+'; btn.title='Tambah foto';
              btn.addEventListener('click', function(){ prevFilesSnapshot = Array.prototype.slice.call(inp.files || []); appendPending = true; console.debug('[setupImageAdds] add-click prevFiles=', prevFilesSnapshot.length); try{ emitDebug('add-click prevFiles='+prevFilesSnapshot.length); }catch(e){} inp.click(); });
              addWrap.appendChild(btn);
              addButtons.appendChild(addWrap);
            }
          }
        }
      }

      // wire input change to merge when appendPending
      inp.addEventListener('change', function(){
        try{ console.debug('[setupImageAdds] change event, appendPending=', appendPending); }catch(e){}
        try{
          if(appendPending){
            // When appendPending is true, we want to add only ONE file per '+' click
            var newly = Array.prototype.slice.call(inp.files || []);
            console.debug('[setupImageAdds] change newly=', newly.length, 'prevSnapshot=', (prevFilesSnapshot||[]).length);
            try{ emitDebug('input.change newly='+newly.length+' prev='+((prevFilesSnapshot||[]).length)); }catch(e){}
            // take only the first selected file to enforce single-file-per-plus behavior
            var toAppend = newly.length > 0 ? [newly[0]] : [];
            // respect max count when merging (count previews including existing ones)
            var maxCount = parseInt(container.getAttribute('data-add-max') || '5', 10) || 5;
            var currentPreviewCount = (container.querySelector('.previews-list') || container).querySelectorAll('.preview-item').length || 0;
            var availableSlots = Math.max(0, maxCount - currentPreviewCount);
            if(availableSlots <= 0) {
              // no space left, ignore appended files
              appendPending = false;
            } else {
              if(toAppend.length > availableSlots) toAppend = toAppend.slice(0, availableSlots);
              var all = (prevFilesSnapshot || []).concat(toAppend);
              try{ var dt = new DataTransfer(); all.forEach(function(f){ dt.items.add(f); }); inp.files = dt.files; }catch(e){ console.warn('Could not merge files', e); }
              appendPending = false;
            }
          }
        }catch(e){ console.error('append handler', e); }
        render();
        try{ var ab = container.querySelector('.add-buttons'); if(ab) { ab.style.display='flex'; container.appendChild(ab); } }catch(e){}
      });

      // initial render
      render();
    });
  }catch(e){ console.error('setupImageAdds error', e); }
}

// auto-initialize for common selectors when DOM ready
document.addEventListener('DOMContentLoaded', function(){
  // default: initialize inputs with container #imagePreviews if present
  if(document.querySelector('#imagePreviews')){
    setupImageAdds('input[type=file][name="images[]"]', '#imagePreviews');
  }
});

// Dismissible banners: preview banner and flash welcome
document.addEventListener('DOMContentLoaded', function(){
  try{
    document.body.addEventListener('click', function(e){
      var t = e.target;
      if(t && t.classList && t.classList.contains('banner-close')){
        var parent = t.closest && t.closest('.preview-banner, .flash-welcome');
        if(parent){ parent.style.transition = 'opacity 220ms ease, max-height 220ms ease'; parent.style.opacity = '0'; parent.style.maxHeight = '0px'; setTimeout(function(){ try{ parent.remove(); }catch(er){} }, 300); }
      }
    });
    // auto-hide flash welcome after 5 seconds
    var fw = document.querySelector('.flash-welcome');
    if(fw){ setTimeout(function(){ try{ fw.style.transition='opacity 400ms ease'; fw.style.opacity = '0'; setTimeout(function(){ try{ fw.remove(); }catch(e){} }, 420); }catch(e){} }, 5000); }
  }catch(e){ console.warn('banner handler init error', e); }
});

// Admin modal handlers (Add / Edit Admin)
document.addEventListener('DOMContentLoaded', function(){
  try{
    var addBtn = document.getElementById('showAddAdmin');
    var addModal = document.getElementById('addAdminModal');
    var editModal = document.getElementById('editAdminModal');

    function openModal(modal){ if(!modal) return; modal.classList.add('open'); modal.setAttribute('aria-hidden','false'); var first = modal.querySelector('input,button,textarea,select'); if(first) first.focus(); }
    function closeModal(modal){ if(!modal) return; modal.classList.remove('open'); modal.setAttribute('aria-hidden','true'); }

    if(addBtn && addModal){ addBtn.addEventListener('click', function(){ openModal(addModal); }); }

    // close buttons
    document.querySelectorAll('[data-modal-close]').forEach(function(btn){ btn.addEventListener('click', function(){ var m = btn.closest('.modal'); if(m) closeModal(m); }); });

    // close on overlay click
    document.querySelectorAll('.modal').forEach(function(modal){ modal.addEventListener('click', function(ev){ if(ev.target === modal) closeModal(modal); }); });

    // close on Escape
    document.addEventListener('keydown', function(ev){ if(ev.key === 'Escape'){ document.querySelectorAll('.modal.open').forEach(function(m){ closeModal(m); }); } });

    // expose edit opener for table buttons
    window.showEditAdmin = function(id, username, fullname, phone){
      if(!editModal) return;
      var idIn = editModal.querySelector('#edit_id');
      var uIn = editModal.querySelector('#edit_username');
      var nIn = editModal.querySelector('#edit_fullname');
      var phIn = editModal.querySelector('#edit_phone');
      var pIn = editModal.querySelector('#edit_password');
      if(idIn) idIn.value = id;
      if(uIn) uIn.value = username;
      if(nIn) nIn.value = fullname;
      if(phIn) phIn.value = phone || '';
      if(pIn) {
        // attempt to prefill the existing login password by requesting the reveal endpoint
        // server enforces permissions; if not allowed or no stored copy exists, leave blank
        try{
          pIn.value = '';
          var notice = editModal.querySelector('#edit_pass_notice');
          if(notice) notice.textContent = 'Memuat password...';
          var fd = new FormData();
          fd.append('_csrf', window.CSRF_TOKEN || '');
          fd.append('id', id);
          fd.append('role', 'admin');
          fetch('./get_user_password.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ return r.text().then(function(text){ try{ return JSON.parse(text); }catch(e){ throw new Error('Non-JSON: '+text); } }); })
            .then(function(j){
              if(j && j.ok){ pIn.value = j.password; if(notice) notice.textContent = 'Password dimuat.'; }
              else { pIn.value = ''; if(notice) notice.textContent = (j && j.error) ? j.error : 'Tidak ada password tersimpan.'; }
            })
            .catch(function(err){ console.warn('prefill password failed', err); pIn.value = ''; if(notice) notice.textContent = 'Gagal memuat password.'; });
        }catch(e){ try{ console.warn('prefill error', e); }catch(_){} }
      }
      openModal(editModal);
    };

    // client-side validation for add form
    var addForm = document.getElementById('addAdminFormModal');
    if(addForm){ addForm.addEventListener('submit', function(e){ var u = addForm.querySelector('input[name="username"]').value||''; var n = addForm.querySelector('input[name="fullname"]').value||''; var p = addForm.querySelector('input[name="password"]').value||''; if(u.trim()===''||n.trim()===''){ alert('Isi username dan nama pemegang.'); e.preventDefault(); return; } if(p.length < 8){ alert('Password minimal 8 karakter.'); e.preventDefault(); return; } }); }

    // client-side validation for edit form
    var editForm = document.getElementById('editAdminForm');
    if(editForm){ editForm.addEventListener('submit', function(e){ var u = editForm.querySelector('input[name="username"]').value||''; var n = editForm.querySelector('input[name="fullname"]').value||''; var p = editForm.querySelector('input[name="password"]').value||''; if(u.trim()===''||n.trim()===''){ alert('Isi username dan nama pemegang.'); e.preventDefault(); return; } if(p !== '' && p.length < 8){ alert('Password minimal 8 karakter.'); e.preventDefault(); return; } }); }

  }catch(er){ console.warn('admin modal init error', er); }
});

// User modal handlers (Add / Edit User)
document.addEventListener('DOMContentLoaded', function(){
  try{
    var addUserBtn = document.getElementById('showAddUser');
    var addUserModal = document.getElementById('addUserModal');
    var editUserModal = document.getElementById('editUserModal');
    function openModal(modal){ if(!modal) return; modal.classList.add('open'); modal.setAttribute('aria-hidden','false'); var first = modal.querySelector('input,button,textarea,select'); if(first) first.focus(); }
    function closeModal(modal){ if(!modal) return; modal.classList.remove('open'); modal.setAttribute('aria-hidden','true'); }
    if(addUserBtn && addUserModal){ addUserBtn.addEventListener('click', function(){ openModal(addUserModal); }); }
    document.querySelectorAll('[data-modal-close]').forEach(function(btn){ btn.addEventListener('click', function(){ var m = btn.closest('.modal'); if(m) closeModal(m); }); });
    document.querySelectorAll('.modal').forEach(function(modal){ modal.addEventListener('click', function(ev){ if(ev.target === modal) closeModal(modal); }); });
    // expose edit opener for users
    window.showEditUser = function(id, username, fullname, phone){
      if(!editUserModal) return;
      var idIn = editUserModal.querySelector('#edit_user_id');
      var uIn = editUserModal.querySelector('#edit_user_username');
      var nIn = editUserModal.querySelector('#edit_user_fullname');
      var phIn = editUserModal.querySelector('#edit_user_phone');
      var pIn = editUserModal.querySelector('#edit_user_password');
      if(idIn) idIn.value = id;
      if(uIn) uIn.value = username;
      if(nIn) nIn.value = fullname;
      if(phIn) phIn.value = phone || '';
      if(pIn){
        pIn.value = '';
        var notice = editUserModal.querySelector('#edit_user_pass_notice');
        if(notice) notice.textContent = 'Memuat password...';
        var fd = new FormData();
        fd.append('_csrf', window.CSRF_TOKEN || '');
        fd.append('id', id);
        fd.append('role', 'user');
        fetch('./get_user_password.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function(r){ return r.text().then(function(text){ try{ return JSON.parse(text); }catch(e){ throw new Error('Non-JSON: '+text); } }); })
          .then(function(j){
            if(j && j.ok){ pIn.value = j.password; if(notice) notice.textContent = 'Password dimuat.'; }
            else { pIn.value = ''; if(notice) notice.textContent = (j && j.error) ? j.error : 'Tidak ada password tersimpan.'; }
          })
          .catch(function(err){ console.warn('prefill user password failed', err); pIn.value = ''; if(notice) notice.textContent = 'Gagal memuat password.'; });
      }
      openModal(editUserModal);
    };
    // validation for add user
    var addUserForm = document.getElementById('addUserFormModal'); if(addUserForm){ addUserForm.addEventListener('submit', function(e){ var u = addUserForm.querySelector('input[name="username"]').value||''; var n = addUserForm.querySelector('input[name="fullname"]').value||''; var p = addUserForm.querySelector('input[name="password"]').value||''; if(u.trim()===''||n.trim()===''){ alert('Isi username dan nama.'); e.preventDefault(); return; } if(p.length < 6){ alert('Password minimal 6 karakter.'); e.preventDefault(); return; } }); }
    var editUserForm = document.getElementById('editUserForm'); if(editUserForm){ editUserForm.addEventListener('submit', function(e){ var u = editUserForm.querySelector('input[name="username"]').value||''; var n = editUserForm.querySelector('input[name="fullname"]').value||''; var p = editUserForm.querySelector('input[name="password"]').value||''; if(u.trim()===''||n.trim()===''){ alert('Isi username dan nama.'); e.preventDefault(); return; } if(p !== '' && p.length < 6){ alert('Password minimal 6 karakter.'); e.preventDefault(); return; } }); }
  }catch(er){ console.warn('user modal init error', er); }
});

// Reveal password handler (delegated) - fetches decrypted password per-row
document.addEventListener('click', function(ev){
  try{
    var t = ev.target;
    if(!t) return;
    if(t.classList && t.classList.contains('reveal-pass')){
      var btn = t;
      var td = btn.closest && btn.closest('td');
      if(!td) return;
      var span = td.querySelector('.pass-value');
      var uid = btn.getAttribute('data-user-id');
      var role = btn.getAttribute('data-role');
      if(!span) return;
      var hidden = span.getAttribute('data-hidden');
      if(hidden === '0'){
        // currently visible -> hide
        span.textContent = '• • • • •';
        span.setAttribute('data-hidden','1');
        return;
      }
      // Always attempt to fetch the stored (encrypted) password for display.
      // If none exists the server will return an appropriate error.
      // fetch decrypted password
      var fd = new FormData();
      // Prefer token embedded on the button (per-row) then fallback to global
      var token = btn.getAttribute('data-csrf') || window.CSRF_TOKEN || '';
      fd.append('_csrf', token);
      fd.append('id', uid);
      fd.append('role', role);
      // use explicit relative path and log responses for debugging
      fetch('./get_user_password.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){
        return r.text().then(function(text){
          try{ return JSON.parse(text); }catch(e){ console.error('get_user_password non-json response', text); throw e; }
        });
      })
      .then(function(j){ console.debug('get_user_password response', j); if(j && j.ok){ span.textContent = j.password; span.setAttribute('data-hidden','0'); } else { alert(j && j.error ? j.error : 'Gagal memuat password'); } })
      .catch(function(err){ console.error('reveal error', err); alert('Gagal meminta password. Cek console dan password_debug.log'); });
    }
  }catch(e){ console.warn('reveal handler', e); }
});

// Toggle / fetch password inside edit modals (eye button)
document.addEventListener('click', function(ev){
  try{
    var t = ev.target;
    if(!t) return;
    if(t.classList && t.classList.contains('toggle-pass')){
      ev.preventDefault();
      var modal = t.closest && t.closest('.modal');
      if(!modal) return;
      // find the password input inside this modal
      var passInput = modal.querySelector('input[type="password"][name="password"], input[type="text"][name="password"]');
      var notice = modal.querySelector('#edit_pass_notice') || modal.querySelector('#edit_user_pass_notice');
      if(!passInput){ return; }
      // if currently masked (type=password) and value empty, attempt to fetch stored password first
      var isMasked = passInput.type === 'password';
      if(isMasked && !passInput.value){
        if(notice) notice.textContent = 'Memuat password...';
        var idInput = modal.querySelector('input[name="edit_id"], input[name="edit_user_id"]');
        var targetId = idInput ? idInput.value : (t.getAttribute('data-user-id') || '');
        // determine role from modal id
        var role = modal.id === 'editAdminModal' || modal.querySelector('#edit_id') ? 'admin' : 'user';
        var fd = new FormData(); fd.append('_csrf', window.CSRF_TOKEN || ''); fd.append('id', targetId); fd.append('role', role);
        fetch('./get_user_password.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function(r){ return r.text().then(function(text){ try{ return JSON.parse(text); }catch(e){ throw new Error('Non-JSON: '+text); } }); })
          .then(function(j){ if(j && j.ok){ passInput.type = 'text'; passInput.value = j.password; t.setAttribute('aria-pressed','true'); if(notice) notice.textContent = 'Password dimuat.'; } else { if(notice) notice.textContent = (j && j.error) ? j.error : 'Tidak ada password tersimpan.'; } })
          .catch(function(err){ console.error('fetch edit password failed', err); if(notice) notice.textContent = 'Gagal memuat password.'; });
        return;
      }
      // toggle visibility
      if(passInput.type === 'password'){
        passInput.type = 'text';
        t.setAttribute('aria-pressed','true');
      } else {
        passInput.type = 'password';
        t.setAttribute('aria-pressed','false');
      }
    }
  }catch(e){ console.warn('toggle-pass handler', e); }
});
