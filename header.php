<?php
// Header partial: expects session already started by pages including this file.
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'user';
$fullname = isset($_SESSION['fullname']) ? htmlspecialchars($_SESSION['fullname']) : '';
// whether a real session user is logged in
$is_logged_in = isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
// fetch current user profile for the profile modal (if logged in)
$profile_user = null;
if($is_logged_in){
  try{
    // Use a separate connection variable for header so we don't close the
    // page's main $conn when header is included into other scripts.
    $hconn = db_connect();
    $stmt = $hconn->prepare('SELECT username, fullname, phone, password_enc, role, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $res = $stmt->get_result();
    if($res && $row = $res->fetch_assoc()){
      $profile_user = $row;
    }
    $stmt->close();
    $hconn->close();
  }catch(Exception $e){ /* ignore errors here to avoid breaking pages */ }
}
$home_srcset = file_exists(__DIR__ . '/icons/home@2x.png') ? 'srcset="icons/home@2x.png 2x"' : '';
// user icon 2x fallback
$user_srcset = file_exists(__DIR__ . '/icons/user@2x.png') ? 'srcset="icons/user@2x.png 2x"' : '';
// Allow admin previewing pages as user via ?as_user=1; in that case render header as user
$previewAsUser = (isset($_GET['as_user']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$role_display = $previewAsUser ? 'user' : $role;
// current script basename to mark active sidebar items
$current_page = basename($_SERVER['PHP_SELF']);
?>
<?php if (!empty($previewAsUser)): ?>
  <div class="preview-banner" role="status">Mode Pratinjau: Anda melihat halaman sebagai <strong>Pengguna</strong> <button class="banner-close" aria-label="Tutup">✖</button></div>
<?php endif; ?>
<div class="site-header">
  <div class="brand">
    <div class="logo"><img src="icons/logo%20istambul.jpg" alt="Pantai Istambul logo"></div>
    <div class="title">Pantai Istambul</div>
    <?php
      // show search box to regular users on the destinations page or homepage
      // we also show it on `index.php` so beranda user memiliki pencarian sama seperti halaman Destinasi
      if($role_display !== 'admin' && in_array(basename($_SERVER['PHP_SELF']), ['destinations.php','index.php'])){
        $val = isset($_GET['q']) ? htmlspecialchars($_GET['q']) : '';
        echo '<form class="header-search" method="get" action="index.php" role="search">';
        echo '<input id="headerSearchInput" type="search" name="q" placeholder="Cari destinasi..." value="'.$val.'">';
        echo '<button type="submit" aria-label="Cari">🔍</button>';
        echo '</form>';
      }
    ?>
  </div>
    <?php if($role_display === 'admin'): ?>
    <div class="header-right">
      <a href="logout.php" class="logout-link no-effect">Logout</a>
    </div>
  <?php endif; ?>
    <?php if($role_display === 'admin'): ?>
    <!-- Left vertical admin sidebar (Canva-like) -->
    <div class="left-sidebar" role="navigation" aria-label="Admin sidebar">
      <button class="sidebar-toggle" aria-pressed="false" aria-label="Toggle sidebar" title="Toggle sidebar">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 6H20" stroke="#0b1220" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 12H20" stroke="#0b1220" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 18H20" stroke="#0b1220" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </button>
      <a class="sidebar-item home-item<?php echo ($current_page === 'index.php') ? ' active' : ''; ?>" href="index.php" title="Home" aria-label="Home" data-label="Home">
        <span class="icon"><img src="icons/home.png" <?php echo $home_srcset; ?> alt="Home"></span>
        <span class="label">Home</span>
      </a>
      <a class="sidebar-item<?php echo ($current_page === 'add_place.php' || $current_page === 'edit_place.php') ? ' active' : ''; ?>" href="add_place.php" title="Input/Edit Data" aria-label="Input/Edit Data" data-label="Input/Edit Data">
        <span class="icon"><img src="icons/input.png" alt="Input/Edit Data"></span>
        <span class="label">Input/Edit Data</span>
      </a>
      <a class="sidebar-item<?php echo ($current_page === 'destinations.php') ? ' active' : ''; ?>" href="destinations.php" title="Destinasi" aria-label="Destinasi" data-label="Destinasi">
        <span class="icon"><img src="icons/destinasi.png" alt="Destinasi"></span>
        <span class="label">Destinasi</span>
      </a>
      <a class="sidebar-item<?php echo ($current_page === 'transaction.php') ? ' active' : ''; ?>" href="transaction.php" title="Transaksi" aria-label="Transaksi" data-label="Transaksi">
        <span class="icon"><img src="icons/transaksi.png" alt="Transaksi"></span>
        <span class="label">Transaksi</span>
      </a>
      <a class="sidebar-item<?php echo ($current_page === 'reports.php') ? ' active' : ''; ?>" href="reports.php" title="Laporan" aria-label="Laporan" data-label="Laporan">
        <span class="icon"><img src="icons/laporan.png" alt="Laporan"></span>
        <span class="label">Laporan</span>
      </a>
      <a class="sidebar-item<?php echo ($current_page === 'preview_user.php') ? ' active' : ''; ?>" href="preview_user.php" title="Tampilan Halaman User" aria-label="Tampilan Halaman User" data-label="Tampilan Halaman User">
        <span class="icon"><img src="icons/user.png" <?php echo $user_srcset; ?> alt="Tampilan User"></span>
        <span class="label">Tampilan Halaman User</span>
      </a>
      
    </div>
  <?php else: ?>
    <nav>
      <?php if($is_logged_in): ?>
        <a href="index.php" class="nav-btn" aria-label="Beranda">Beranda</a>
        <!-- Cart icon visible for logged-in users too (hidden on login.php) -->
          <?php if($current_page !== 'login.php'): ?>
          <a href="cart_page.php" id="cartAnchor" class="nav-btn" aria-label="Keranjang Belanja" title="Keranjang Belanja" onclick="(function(ev){ ev.preventDefault(); try{ if(typeof window.IS_LOGGED_IN !== 'undefined' && !window.IS_LOGGED_IN){ if(window.showLoginBlinkAndRedirect) return window.showLoginBlinkAndRedirect(); window.location='login.php'; return; } // navigate to server-backed cart page (session)
                    window.location = 'cart_page.php'; }catch(e){ console.error(e); alert('Gagal membuka keranjang.'); } })(event)"><span class="cart-icon">🛒</span><span id="cartCount" class="cart-count" aria-hidden="true">0</span></a>
        <?php endif; ?>
        <!-- Profile button -->
        <?php if($current_page !== 'login.php'): ?>
          <button id="profileBtn" type="button" class="nav-btn btn icon-home" aria-label="Profil" title="Profil Pengguna" style="display:inline-flex;align-items:center;border:0;background:transparent;padding:0">
            <img src="icons/icon pengguna.png" alt="Profil" style="width:38px;height:38px;border-radius:50%;object-fit:cover;box-shadow:0 6px 18px rgba(11,15,30,0.08)">
          </button>
        <?php endif; ?>
        <a href="logout.php" class="nav-btn cta no-effect">Logout</a>
      <?php else: ?>
        <a href="index.php" class="nav-btn" aria-label="Beranda">Beranda</a>
        <!-- Cart icon and Buy Now button for user shopping (hidden on login.php) -->
          <?php if($current_page !== 'login.php'): ?>
          <a href="cart_page.php" id="cartAnchor" class="nav-btn" aria-label="Keranjang Belanja" title="Keranjang Belanja" onclick="(function(ev){ ev.preventDefault(); try{ if(typeof window.IS_LOGGED_IN !== 'undefined' && !window.IS_LOGGED_IN){ if(window.showLoginBlinkAndRedirect) return window.showLoginBlinkAndRedirect(); window.location='login.php'; return; } // navigate to server-backed cart page (session)
                    window.location = 'cart_page.php'; }catch(e){ console.error(e); alert('Gagal membuka keranjang.'); } })(event)"><span class="cart-icon">🛒</span><span id="cartCount" class="cart-count" aria-hidden="true">0</span></a>
        <?php endif; ?>
        <?php if($current_page !== 'login.php'): ?>
          <?php if($current_page !== 'login.php' && $current_page !== 'index.php'): ?>
            <a href="#" id="buyNowBtn" class="nav-btn cta" style="margin-left:6px">Beli tiket sekarang</a>
          <?php endif; ?>
          <a href="login.php" class="nav-btn cta no-effect" style="margin-left:8px">Login</a>
          <a href="register.php" class="nav-btn" style="margin-left:8px">Daftar</a>
        <?php endif; ?>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</div>

  <?php if($role_display === 'admin'): ?>
  <script>
    // If the left-sidebar exists, add a class to body so we can offset content
    (function(){
      try{
        var check = document.querySelector('.left-sidebar');
            if(check){
              // mark page as having the admin sidebar in top-bar mode
              document.documentElement.classList.add('has-top-sidebar');
              document.body.classList.add('has-top-sidebar');
            }
      }catch(e){ /* ignore */ }
    })();
  </script>
<?php endif; ?>

<!-- Core site JS -->
<!-- expose CSRF token and user info to JS -->
<script>window.CSRF_TOKEN = '<?php echo csrf_token(); ?>';</script>
<script>window.IS_LOGGED_IN = <?php echo $is_logged_in ? 'true' : 'false'; ?>;</script>
<script>window.USER_ID = <?php echo $is_logged_in ? intval($_SESSION['user_id']) : 'null'; ?>;</script>
<script src="scripts.js"></script>
<script>
// Password reveal toggle (delegated)
document.addEventListener('click', function(ev){
  var btn = ev.target.closest ? ev.target.closest('.pw-toggle') : null;
  if(!btn) return;
  ev.preventDefault();
  var wrap = btn.closest('.pw-wrap');
  if(!wrap) return;
  var input = wrap.querySelector('.pw-input');
  if(!input) return;
  // helper to hide and clear timer
  function hideNow(b, inp){
    try{ inp.type = 'password'; b.classList.remove('visible'); b.setAttribute('aria-label','Tampilkan password'); }catch(e){}
    try{ if(b.dataset.pwtimer){ clearTimeout(Number(b.dataset.pwtimer)); delete b.dataset.pwtimer; } }catch(e){}
  }

  if(input.type === 'password'){
    // show
    input.type = 'text';
    btn.classList.add('visible');
    btn.setAttribute('aria-label','Sembunyikan password');
    // clear existing timer
    try{ if(btn.dataset.pwtimer){ clearTimeout(Number(btn.dataset.pwtimer)); delete btn.dataset.pwtimer; } }catch(e){}
    // auto-hide after 8s
    try{ var tid = setTimeout(function(){ hideNow(btn,input); }, 15000); btn.dataset.pwtimer = String(tid); }catch(e){}
  } else {
    // hide immediately
    hideNow(btn,input);
  }
});

// Also allow toggle on keypress (Enter/Space) when button focused
document.addEventListener('keydown', function(ev){
  var t = ev.target;
  if(t && t.classList && t.classList.contains('pw-toggle') && (ev.key === ' ' || ev.key === 'Enter')){
    ev.preventDefault(); t.click();
  }
});
</script>

<!-- home icon on left -->
<!-- header-actions removed: home icon is included in header/top-right actions where appropriate -->

<!-- Site footer (fixed) -->
<div class="site-footer" role="contentinfo">
  <div class="site-footer-inner">
    <div class="copyright">&copy; <?php echo date('Y'); ?> Pantai Istambul. Hak cipta dilindungi undang-undang.</div>
    <div class="by">by : <strong>Moesleyboys</strong></div>
    <div class="social">
      <a href="https://facebook.com/moesleyboys" target="_blank" rel="noopener noreferrer" aria-label="Facebook Moesleyboys" class="social-link">
        <img src="icons/logofb.png" alt="Facebook Moesleyboys">
      </a>
      <a href="https://instagram.com/moesleyboys" target="_blank" rel="noopener noreferrer" aria-label="Instagram Moesleyboys" class="social-link">
        <img src="icons/logoig.png" alt="Instagram Moesleyboys">
      </a>
      <a href="https://www.tiktok.com/@moesleyboys" target="_blank" rel="noopener noreferrer" aria-label="TikTok Moesleyboys" class="social-link">
        <img src="icons/logott.png" alt="TikTok Moesleyboys">
      </a>
      <a href="https://www.youtube.com/@moesleyboys" target="_blank" rel="noopener noreferrer" aria-label="YouTube Moesleyboys" class="social-link">
        <img src="icons/logoyt.png" alt="YouTube Moesleyboys">
      </a>
      <span class="social-handle">| moesleyboys</span>
    </div>
  </div>
</div>
    <!-- Shared Photo viewer modal (available on all pages) -->
    <div id="photoViewerModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.7);align-items:center;justify-content:center;z-index:2147483648">
      <div style="width:92%;max-width:900px;background:#fff;border-radius:8px;padding:12px;position:relative;display:flex;flex-direction:column;align-items:center;gap:8px">
        <div style="width:100%;display:flex;justify-content:flex-end"><button id="pvClose" aria-label="Tutup" style="padding:6px 10px;border-radius:8px;position:relative;z-index:80">✖</button></div>
        <div style="width:100%;display:flex;align-items:center;gap:12px;justify-content:center">
          <button id="pvPrev" style="padding:8px 12px;border-radius:8px">&lt;</button>
          <div class="pv-image-wrapper" style="width:100%;max-width:760px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;padding:8px;border-radius:6px">
            <img id="pvImage" src="" alt="" style="max-width:100%;max-height:70vh;object-fit:contain;border-radius:6px;display:block !important;transition:transform .18s ease;transform-origin:center center;">
            <div class="pv-zoom-controls" style="position:absolute;bottom:12px;left:50%;transform:translateX(-50%);display:flex;gap:8px;z-index:90;">
              <button id="pvZoomOut" aria-label="zoom out" style="padding:6px 10px;border-radius:8px">-</button>
              <button id="pvZoomIn" aria-label="zoom in" style="padding:6px 10px;border-radius:8px">+</button>
            </div>
          </div>
          <button id="pvNext" style="padding:8px 12px;border-radius:8px">&gt;</button>
        </div>
        <div style="width:100%;display:flex;justify-content:center"><div id="pvCounter" style="color:#334155"></div></div>
      </div>
    </div>

    <script>
    // Shared photo viewer logic for 'Lihat foto' buttons across pages
    var _pvImages = [];
    var _pvIndex = 0;
    var _pvZoom = 1;
    var _pvMinZoom = 0.5, _pvMaxZoom = 3;

    function pvSetZoom(scale){
      var imgEl = document.getElementById('pvImage');
      if(!imgEl) return;
      _pvZoom = Math.max(_pvMinZoom, Math.min(_pvMaxZoom, scale));
      // animate zoom: quick then slow (fast start, easing out)
      try{
        // use a short transition with an ease-out cubic-bezier for quick->slow feel
        imgEl.style.transition = 'transform 280ms cubic-bezier(0.0, 0.0, 0.2, 1)';
        imgEl.style.transform = 'translateX(0) scale(' + _pvZoom + ')';
        var tidy = function(){ try{ imgEl.removeEventListener('transitionend', tidy); }catch(e){} try{ imgEl.style.transition = ''; }catch(e){} };
        imgEl.addEventListener('transitionend', tidy, {once:true});
      }catch(e){ imgEl.style.transform = 'scale(' + _pvZoom + ')'; }
      var counter = document.getElementById('pvCounter');
      if(counter) counter.textContent = (_pvIndex+1) + ' / ' + _pvImages.length + ' (x' + _pvZoom.toFixed(2) + ')';
    }

    function openPhotoViewer(el_or_placeId){
      try{
        var placeId = null;
        var clickedSrc = null;
        if(el_or_placeId && el_or_placeId.getAttribute){
          placeId = el_or_placeId.getAttribute('data-place-id');
          if(el_or_placeId.tagName === 'IMG') clickedSrc = el_or_placeId.src;
        } else if(el_or_placeId){
          placeId = String(el_or_placeId);
        }
        if(!placeId) return alert('ID objek tidak tersedia.');
        fetch('get_place_images.php?place_id=' + encodeURIComponent(placeId)).then(function(res){ return res.json(); }).then(function(arr){
          _pvImages = Array.isArray(arr) ? arr : [];
          if(!_pvImages || !_pvImages.length) return alert('Tidak ada foto.');
          // Determine start index from clicked image src if provided
          _pvIndex = 0;
          if(clickedSrc){
            try{
              var u = new URL(clickedSrc, window.location.href);
              var fileParam = u.searchParams.get('file');
              if(fileParam){
                for(var i=0;i<_pvImages.length;i++){ if(_pvImages[i] === fileParam){ _pvIndex = i; break; } }
              } else {
                var cs = decodeURIComponent(clickedSrc).split('/').pop();
                for(var j=0;j<_pvImages.length;j++){ if(decodeURIComponent(_pvImages[j]).split('/').pop() === cs){ _pvIndex = j; break; } }
              }
            }catch(e){}
          }
          _pvZoom = 1;
          var modal = document.getElementById('photoViewerModal');
          var imgEl = document.getElementById('pvImage');
          var counter = document.getElementById('pvCounter');
          imgEl.style.transform = 'scale(1)';
          imgEl.src = 'serve_image.php?file=' + encodeURIComponent(_pvImages[_pvIndex]);
          if(counter) counter.textContent = (_pvIndex+1) + ' / ' + _pvImages.length + ' (x' + _pvZoom.toFixed(2) + ')';
          modal.style.display = 'flex';
        }).catch(function(err){ console.error('fetch images failed', err); alert('Gagal mengambil daftar foto.'); });
      }catch(e){ console.error(e); alert('Terjadi kesalahan.'); }
    }

    function pvShow(){
      var imgEl = document.getElementById('pvImage');
      var counter = document.getElementById('pvCounter');
      _pvZoom = 1; if(imgEl) imgEl.style.transform = 'scale(1)';
      if(imgEl) imgEl.src = 'serve_image.php?file=' + encodeURIComponent(_pvImages[_pvIndex]);
      if(counter) counter.textContent = (_pvIndex+1) + ' / ' + _pvImages.length + ' (x' + _pvZoom.toFixed(2) + ')';
    }

    function pvAnimateSwap(newSrc, dir){
      var imgEl = document.getElementById('pvImage');
      if(!imgEl) return;
      var curScale = _pvZoom || 1;
      var outX = (dir === 'left') ? '-20%' : '20%';
      var inX = (dir === 'left') ? '20%' : '-20%';

      // ensure we animate via inline styles so scale and translate compose together
      imgEl.style.transition = 'transform .28s ease, opacity .22s ease';
      // start outgoing: translate out + keep current scale
      imgEl.style.transform = 'translateX(' + outX + ') scale(' + curScale + ')';
      imgEl.style.opacity = '0';

      // preload new image
      var tmp = new Image();
      tmp.onload = function(){
        // when outgoing transition finishes, swap src and animate in
        var onOut = function(){
          imgEl.removeEventListener('transitionend', onOut);
          // set src to new image but position it off-screen by setting transform to inX
          imgEl.src = newSrc;
          // place it just offscreen on the opposite side
          imgEl.style.transform = 'translateX(' + inX + ') scale(' + curScale + ')';
          imgEl.style.opacity = '0';
          // force frame then animate to center
          requestAnimationFrame(function(){
            requestAnimationFrame(function(){
              imgEl.style.transform = 'translateX(0) scale(' + curScale + ')';
              imgEl.style.opacity = '1';
            });
          });
          // cleanup after animation
          var onIn = function(){ imgEl.removeEventListener('transitionend', onIn); imgEl.style.transition = ''; };
          imgEl.addEventListener('transitionend', onIn, {once:true});
        };
        imgEl.addEventListener('transitionend', onOut, {once:true});
      };
      tmp.onerror = function(){
        console.error('Failed to preload image', newSrc);
        // fallback to direct swap
        imgEl.style.transition = '';
        imgEl.style.transform = 'scale(' + curScale + ')';
        imgEl.style.opacity = '1';
        imgEl.src = newSrc;
      };
      tmp.src = newSrc;
    }

    document.addEventListener('DOMContentLoaded', function(){
      try{
        var prev = document.getElementById('pvPrev');
        var next = document.getElementById('pvNext');
        var closeBtn = document.getElementById('pvClose');
        var zoomIn = document.getElementById('pvZoomIn');
        var zoomOut = document.getElementById('pvZoomOut');

        prev && prev.addEventListener('click', function(){
          if(_pvImages.length===0) return;
          _pvIndex = (_pvIndex - 1 + _pvImages.length) % _pvImages.length;
          // animate swap to left
          var newSrc = 'serve_image.php?file=' + encodeURIComponent(_pvImages[_pvIndex]);
          pvAnimateSwap(newSrc, 'left');
        });
        next && next.addEventListener('click', function(){
          if(_pvImages.length===0) return;
          _pvIndex = (_pvIndex + 1) % _pvImages.length;
          // animate swap to right
          var newSrc = 'serve_image.php?file=' + encodeURIComponent(_pvImages[_pvIndex]);
          pvAnimateSwap(newSrc, 'right');
        });
        closeBtn && closeBtn.addEventListener('click', function(){ document.getElementById('photoViewerModal').style.display = 'none'; document.getElementById('pvImage').src = ''; });

        zoomIn && zoomIn.addEventListener('click', function(){ pvSetZoom(_pvZoom * 1.2); });
        zoomOut && zoomOut.addEventListener('click', function(){ pvSetZoom(_pvZoom / 1.2); });

        document.addEventListener('keydown', function(e){ if(document.getElementById('photoViewerModal').style.display !== 'flex') return; if(e.key === 'ArrowLeft'){ prev && prev.click(); } else if(e.key === 'ArrowRight'){ next && next.click(); } else if(e.key === 'Escape'){ closeBtn && closeBtn.click(); } else if(e.key === '+'){ pvSetZoom(_pvZoom * 1.2); } else if(e.key === '-'){ pvSetZoom(_pvZoom / 1.2); } });

        // Make thumbnails clickable: open the photo viewer when user clicks the thumbnail image
        document.addEventListener('click', function(ev){
          var img = ev.target && ev.target.closest ? ev.target.closest('img.place-thumb') : null;
          if(img){ ev.preventDefault(); try{ openPhotoViewer(img); }catch(e){} }
        });

      }catch(e){ /* ignore */ }
    });
    </script>
    <script>
    // Ensure sticky footer does not cover checkout/cart controls.
    // Measure the site footer height and add bottom padding to scrollable lists.
    (function(){
      function adjustFooterPadding(){
        try{
          var footer = document.querySelector('.site-footer');
          if(!footer) return;
          var fh = footer.offsetHeight || 0;
          // add some extra breathing room
          var pad = fh + 24;

          var cartItems = document.getElementById('cartItems');
          if(cartItems){ cartItems.style.paddingBottom = pad + 'px'; }

          // common checkout list selectors used across pages
          var sel = ['.order-list', '.order-items', '#orderList', '.checkout-items'];
          sel.forEach(function(s){
            var els = document.querySelectorAll(s);
            els.forEach(function(el){
              try{
                var cur = parseInt(window.getComputedStyle(el).paddingBottom) || 0;
                if(cur < pad) el.style.paddingBottom = pad + 'px';
              }catch(e){}
            });
          });
        }catch(e){ console.error('adjustFooterPadding error', e); }
      }

      document.addEventListener('DOMContentLoaded', function(){
        adjustFooterPadding();
        window.addEventListener('resize', adjustFooterPadding);
        // watch for dynamic changes (e.g., items loaded async) and re-adjust
        try{
          var mo = new MutationObserver(function(){ adjustFooterPadding(); });
          mo.observe(document.body, { childList: true, subtree: true });
        }catch(e){}
      });
    })();
    </script>
    <script>
    // Profile modal open/close behavior
    document.addEventListener('DOMContentLoaded', function(){
      try{
        var pb = document.getElementById('profileBtn');
        var pm = document.getElementById('profileModal');
        var pc = document.getElementById('profileClose');
        if(pb && pm){
          pb.addEventListener('click', function(ev){
            try{ ev.preventDefault(); ev.stopPropagation(); }catch(e){}
            // Reset modal to profile view (hide edit form) every time it's opened
            try{
              var editFormWrap = document.getElementById('profileEditForm');
              var cardUsername = document.getElementById('profileCardUsername');
              var cardNama = document.getElementById('profileCardNama');
              var cardPhone = document.getElementById('profileCardPhone');
              var cardPass = document.getElementById('profileCardPassword');
              var editBtnEl = document.getElementById('profileEditBtn');
              if(editFormWrap) editFormWrap.style.display = 'none';
              if(cardUsername) cardUsername.style.display = 'block';
              if(cardNama) cardNama.style.display = 'block';
              if(cardPhone) cardPhone.style.display = 'block';
              if(cardPass) cardPass.style.display = 'block';
              if(editBtnEl) editBtnEl.style.display = 'inline-flex';
            }catch(e){}
            pm.style.display = 'flex';
            // focus inside modal for accessibility
            var foc = pm.querySelector('button, [tabindex], a'); if(foc && foc.focus) foc.focus();
          });
        }
        if(pc && pm){ pc.addEventListener('click', function(){ pm.style.display = 'none'; }); }
        // close when clicking outside the content box
        if(pm){ pm.addEventListener('click', function(ev){ if(ev.target === pm){ pm.style.display = 'none'; } }); }
        // allow Escape key to close
        document.addEventListener('keydown', function(e){ if(e.key === 'Escape' && pm && pm.style.display === 'flex'){ pm.style.display = 'none'; } });
      }catch(e){ /* ignore */ }
    });
    </script>
    <script>
    // Profile edit behavior: toggle edit form and submit via AJAX
    document.addEventListener('DOMContentLoaded', function(){
      try{
        var editBtn = document.getElementById('profileEditBtn');
        var editFormWrap = document.getElementById('profileEditForm');
        var cardUsername = document.getElementById('profileCardUsername');
        var cardNama = document.getElementById('profileCardNama');
        var cardPhone = document.getElementById('profileCardPhone');
        var cardPass = document.getElementById('profileCardPassword');
        var frm = document.getElementById('frmProfileEdit');
        var cancelBtn = document.getElementById('cancelProfileEdit');
        var saveBtn = document.getElementById('saveProfileEdit');
        if(editBtn && editFormWrap){
          editBtn.addEventListener('click', function(ev){ ev.preventDefault(); editFormWrap.style.display = 'block'; cardUsername.style.display='none'; cardNama.style.display='none'; cardPhone.style.display='none'; cardPass.style.display='none'; editBtn.style.display='none'; });
        }
        if(cancelBtn){ cancelBtn.addEventListener('click', function(){ editFormWrap.style.display='none'; cardUsername.style.display='block'; cardNama.style.display='block'; cardPhone.style.display='block'; cardPass.style.display='block'; if(editBtn) editBtn.style.display='inline-flex'; }); }
        if(frm){
          frm.addEventListener('submit', function(ev){ ev.preventDefault(); if(!window.CSRF_TOKEN){ alert('Token CSRF tidak tersedia'); return; }
            var data = new FormData(frm);
            data.append('_csrf', window.CSRF_TOKEN);
            saveBtn.disabled = true; saveBtn.textContent = 'Menyimpan...';
            fetch('profile_update.php', { method: 'POST', credentials: 'same-origin', body: data }).then(function(res){ return res.json(); }).then(function(json){ saveBtn.disabled = false; saveBtn.textContent = 'Simpan Perubahan'; if(json && json.success){
              // update displayed cards
              if(json.username) { cardUsername.querySelector('div:nth-child(2)').textContent = json.username; }
              if(json.fullname){ var h = document.querySelector('#profileModal h2'); if(h) h.textContent = 'Halo, ' + json.fullname + '!'; cardNama.querySelector('div:nth-child(2)').textContent = json.fullname; }
              if(json.phone) { cardPhone.querySelector('div:nth-child(2)').textContent = json.phone; }
              // update session fullname in header display if present
              try{ var hdrName = document.querySelector('.brand .title'); /* leave unchanged */ }catch(e){}
              alert(json.message || 'Perubahan tersimpan.');
              // hide form
              editFormWrap.style.display='none'; cardUsername.style.display='block'; cardNama.style.display='block'; cardPhone.style.display='block'; cardPass.style.display='block'; if(editBtn) editBtn.style.display='inline-flex';
            } else {
              alert((json && json.message) ? json.message : 'Gagal menyimpan perubahan.');
            } }).catch(function(err){ saveBtn.disabled=false; saveBtn.textContent='Simpan Perubahan'; alert('Terjadi kesalahan jaringan.'); console.error(err); });
          });
        }
      }catch(e){ /* ignore */ }
    });
    </script>
    <!-- Cart modal -->
    <div id="cartModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);align-items:center;justify-content:center;z-index:2147483650">
      <div style="width:96%;max-width:1100px;max-height:calc(100vh - 64px);background:#fff;border-radius:12px;padding:24px;position:relative;box-shadow:0 24px 80px rgba(2,6,23,0.36);overflow:auto;">
        <button id="cartClose" aria-label="Tutup" style="position:absolute;right:14px;top:14px;padding:8px 10px;border-radius:8px">✖</button>
        <h3 style="margin:0 0 12px 0">Keranjang Belanja</h3>
        <div id="cartItems" style="max-height:60vh;overflow:auto;margin-top:8px;padding-right:6px"></div>
        <div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
          <div id="cartTotal" style="font-weight:800"></div>
          <div><button id="cartCheckout" class="nav-btn cta">Checkout</button></div>
        </div>
      </div>
    </div>
        <!-- Profile modal: shows user details (Username, Nama, No. Telepon/Hp, Password) -->
        <div id="profileModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);align-items:center;justify-content:center;z-index:2147483660">
          <div style="width:88vmin;height:88vmin;max-width:1200px;max-height:1200px;background:#fff;border-radius:10px;padding:22px;position:relative;box-shadow:0 28px 100px rgba(2,6,23,0.32);display:flex;flex-direction:column;overflow:auto">
            <button id="profileClose" aria-label="Tutup" style="position:absolute;right:14px;top:14px;padding:6px 10px;border-radius:6px">✖</button>
            <!-- Square layout: two columns inside a square -->
            <div style="display:flex;flex:1;gap:22px;align-items:stretch;">
              <!-- Left column: avatar + basic info -->
              <div style="flex:0 0 36%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:12px">
                <div style="font-size:14px;font-weight:700;color:#0b1220;margin-bottom:8px">Profil Pengguna</div>
                <div style="width:220px;height:220px;border-radius:8px;overflow:hidden;box-shadow:0 18px 48px rgba(2,6,23,0.08)">
                  <img src="icons/icon pengguna.png" alt="Avatar" style="width:100%;height:100%;object-fit:cover;display:block">
                </div>
                <h2 style="margin:0;font-size:20px;font-weight:900;color:#0b1220;text-align:center"><?php echo isset($profile_user['fullname']) ? htmlspecialchars($profile_user['fullname']) : ''; ?></h2>
                <div style="color:#6b7280;font-size:14px;text-align:center">Role: <?php echo isset($profile_user['role']) ? htmlspecialchars($profile_user['role']) : ''; ?></div>
                <div style="color:#6b7280;font-size:13px;text-align:center">Bergabung: <?php echo isset($profile_user['created_at']) ? htmlspecialchars($profile_user['created_at']) : ''; ?></div>
                <div style="margin-top:8px">
                  <button id="profileEditBtn" type="button" class="btn" style="font-size:13px;padding:8px 12px;border-radius:8px;cursor:pointer">Edit Profil</button>
                </div>
              </div>
              <!-- Right column: detail cards in 2x2 grid -->
              <div style="flex:1;display:grid;grid-template-columns:repeat(2,1fr);grid-auto-rows:1fr;gap:16px;padding:8px">
                <div id="profileCardUsername" style="background:var(--card-bg);padding:16px;border-radius:10px;box-shadow:0 12px 32px rgba(2,6,23,0.05)">
                  <div style="color:#6b7280;font-size:13px">Username</div>
                  <div style="font-weight:900;color:#0b1220;margin-top:8px;font-size:18px"><?php echo isset($profile_user['username']) ? htmlspecialchars($profile_user['username']) : ''; ?></div>
                </div>
                <div id="profileCardNama" style="background:var(--card-bg);padding:16px;border-radius:10px;box-shadow:0 12px 32px rgba(2,6,23,0.05)">
                  <div style="color:#6b7280;font-size:13px">Nama</div>
                  <div style="font-weight:900;color:#0b1220;margin-top:8px;font-size:18px"><?php echo isset($profile_user['fullname']) ? htmlspecialchars($profile_user['fullname']) : ''; ?></div>
                </div>
                <div id="profileCardPhone" style="background:var(--card-bg);padding:16px;border-radius:10px;box-shadow:0 12px 32px rgba(2,6,23,0.05)">
                  <div style="color:#6b7280;font-size:13px">No. Telepon/Hp</div>
                  <div style="font-weight:900;color:#0b1220;margin-top:8px;font-size:18px"><?php echo isset($profile_user['phone']) ? htmlspecialchars($profile_user['phone']) : ''; ?></div>
                </div>
                <div id="profileCardPassword" style="background:var(--card-bg);padding:16px;border-radius:10px;box-shadow:0 12px 32px rgba(2,6,23,0.05)">
                  <div style="color:#6b7280;font-size:13px">Password</div>
                  <div style="font-weight:900;color:#0b1220;margin-top:8px;font-size:18px">&bull;&bull;&bull;&bull;&bull;</div>
                </div>
                <!-- Edit form (hidden by default) -->
                <div id="profileEditForm" style="display:none;grid-column:1 / span 2;padding:6px;border-radius:8px">
                  <form id="frmProfileEdit" method="post">
                    <?php echo csrf_field(); ?>
                    <label>Username</label>
                    <input type="text" name="username" id="edit_username" required value="<?php echo isset($profile_user['username']) ? htmlspecialchars($profile_user['username']) : ''; ?>">
                    <label>Nama Pemilik</label>
                    <input type="text" name="fullname" id="edit_fullname" required value="<?php echo isset($profile_user['fullname']) ? htmlspecialchars($profile_user['fullname']) : ''; ?>">
                    <label>No. Telepon/Hp</label>
                    <input type="text" name="phone" id="edit_phone" value="<?php echo isset($profile_user['phone']) ? htmlspecialchars($profile_user['phone']) : ''; ?>">
                    <label>Password (kosongkan jika tidak ingin mengganti)</label>
                    <input type="password" name="password" id="edit_password" placeholder="Isi untuk mengganti password">
                    <div style="margin-top:10px;display:flex;gap:8px;justify-content:flex-end">
                      <button type="button" id="cancelProfileEdit" class="btn secondary">Batal</button>
                      <button type="submit" id="saveProfileEdit" class="btn">Simpan Perubahan</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          </div>
        </div>

    <script>
    // Cart modal rendering and controls (uses localStorage 'pi_cart')
    (function(){
      // Use a per-user namespaced key so each logged-in user has a separate cart
      window.getCartKey = function(){ try{ if(window.IS_LOGGED_IN && window.USER_ID){ return 'pi_cart_user_' + String(window.USER_ID); } return 'pi_cart'; }catch(e){ return 'pi_cart'; } };
      function loadCart(){ try{ var key = (window.getCartKey ? window.getCartKey() : 'pi_cart'); var s = localStorage.getItem(key); return s ? JSON.parse(s) : {}; }catch(e){ return {}; } }
      function saveCart(c){ try{ var key = (window.getCartKey ? window.getCartKey() : 'pi_cart'); localStorage.setItem(key, JSON.stringify(c)); }catch(e){} updateBadge(); }
      function updateBadge(){ var el = document.getElementById('cartCount'); if(!el) return; if(typeof window.IS_LOGGED_IN !== 'undefined' && !window.IS_LOGGED_IN){ el.textContent = 0; el.classList.add('zero'); return; } var cart = loadCart(); var total = 0; Object.keys(cart).forEach(function(k){ total += parseInt(cart[k].qty) || 0; }); el.textContent = total; if(total===0) el.classList.add('zero'); else el.classList.remove('zero'); }
        // checkbox to include item in checkout
        var chk = document.createElement('input'); chk.type = 'checkbox'; chk.className = 'order-item-checkbox'; chk.setAttribute('data-id', it.id);
        // if the modal was opened via openCart() and the UI should start unchecked, honor that without persisting
        if(window.cartModalForceUnchecked){ chk.checked = false; } else { chk.checked = (typeof it.checked === 'undefined') ? true : !!it.checked; }
        chk.style.marginRight = '10px';
        // attach price metadata for easier total calculation
        try{ row.setAttribute('data-price', String(it.price || 0)); row.setAttribute('data-id', String(it.id || '')); }catch(e){}
        var leftWrap = document.createElement('div'); leftWrap.style.display = 'flex'; leftWrap.style.alignItems = 'center'; leftWrap.style.flex = '1';
        var left = document.createElement('div'); left.style.flex = '1';
        var priceText = 'Rp ' + (parseInt(it.price)||0).toLocaleString();
        if(it && it.satuan){ priceText += ' / ' + String(it.satuan); }
        left.innerHTML = '<div style="font-weight:800">' + (it.name || ('#'+it.id)) + '</div><div class="muted" style="font-size:13px">' + priceText + '</div>';
        // thumbnail image (1cm) before the name
        var img = document.createElement('img');
        img.className = 'cart-thumb';
        img.alt = it.name || '';
        img.style.width = '1cm'; img.style.height = '1cm'; img.style.objectFit = 'cover'; img.style.borderRadius = '6px'; img.style.marginRight = '10px'; img.style.flex = '0 0 auto';
        // placeholder while fetching real thumbnail
        img.src = 'icons/icon tempat.png';
        leftWrap.appendChild(chk); leftWrap.appendChild(img); leftWrap.appendChild(left);
        var mid = document.createElement('div'); mid.style.margin='0 12px'; mid.innerHTML = '<input type="number" min="1" value="'+(parseInt(it.qty)||1)+'" data-id="'+it.id+'" class="cart-qty" style="width:68px;padding:6px;border-radius:6px;border:1px solid #e6e9ef">';
        var right = document.createElement('div');
        // create remove button with direct handler to ensure it works reliably
        var rmBtn = document.createElement('button'); rmBtn.type = 'button'; rmBtn.className = 'cart-remove'; rmBtn.setAttribute('data-id', it.id); rmBtn.style.background = '#fff'; rmBtn.style.border = '1px solid #e6e9ef'; rmBtn.style.padding = '6px 8px'; rmBtn.style.borderRadius = '6px'; rmBtn.style.cursor = 'pointer'; rmBtn.textContent = 'Hapus';
        rmBtn.addEventListener('click', function(ev){ ev.preventDefault(); try{ var id = this.getAttribute('data-id'); if(!id) return; if(window.cartRemove && typeof window.cartRemove === 'function'){ window.cartRemove(id); } else { var c = loadCart(); if(c && c[id]){ delete c[id]; saveCart(c); renderCart(); } } }catch(e){ console.error('remove click error', e); } });
        right.appendChild(rmBtn);
        row.appendChild(leftWrap); row.appendChild(mid); row.appendChild(right); container.appendChild(row);
        // asynchronously try to load a real thumbnail for this place
        (function(placeId, imgEl){ try{
          fetch('get_place_images.php?place_id=' + encodeURIComponent(placeId)).then(function(res){ return res.json(); }).then(function(arr){ if(Array.isArray(arr) && arr.length){ var fname = arr[0]; try{ imgEl.src = 'serve_image.php?file=' + encodeURIComponent(fname); }catch(e){} } }); }catch(e){} })(it.id, img);
        // If the item lacks a 'satuan', fetch it from server and persist to localStorage so unit is shown
        (function(placeId, itObj, priceNode){ try{
          if(itObj && (!itObj.satuan || String(itObj.satuan).trim() === '')){
            fetch('place_info.php?place_id=' + encodeURIComponent(placeId)).then(function(res){ return res.json(); }).then(function(json){ if(json && json.satuan){ try{ itObj.satuan = json.satuan; var cart = loadCart(); if(cart && cart[placeId]){ cart[placeId].satuan = json.satuan; saveCart(cart); }
                  // update displayed price text
                  if(priceNode){ var base = 'Rp ' + (parseInt(itObj.price)||0).toLocaleString(); priceNode.textContent = base + ' / ' + String(json.satuan); }
                } } }).catch(function(){/*ignore*/});
          }
        }catch(e){} })(it.id, it, left.querySelector('.muted'));
        // Only include in total if checked
        if(chk.checked){ totalPrice += (parseInt(it.price)||0) * (parseInt(it.qty)||1); }
      }); document.getElementById('cartTotal').textContent = 'Total: Rp ' + totalPrice.toLocaleString(); }
      // update modal total based on current checkbox states in DOM (does not persist)
      function updateCartModalTotal(){ try{ var container = document.getElementById('cartItems'); if(!container) return; var rows = container.querySelectorAll('.cart-item'); var total = 0; rows.forEach(function(r){ try{ var cb = r.querySelector && r.querySelector('.order-item-checkbox'); if(!cb || !cb.checked) return; var price = parseFloat(r.getAttribute('data-price') || '0') || 0; var qtyEl = r.querySelector && r.querySelector('.cart-qty'); var qty = qtyEl ? Math.max(1, parseInt(qtyEl.value||'1')) : 1; total += price * qty; }catch(e){} }); var el = document.getElementById('cartTotal'); if(el) el.textContent = 'Total: Rp ' + (total||0).toLocaleString(); }catch(e){ console.error('updateCartModalTotal error', e); } }
      function openCart(){ try{ window.cartModalForceUnchecked = true; }catch(e){}
        renderCart(); // renderCart will respect cartModalForceUnchecked
        try{ delete window.cartModalForceUnchecked; }catch(e){ window.cartModalForceUnchecked = false; }
        // ensure displayed total resets to 0
        try{ updateCartModalTotal(); }catch(e){}
        var m = document.getElementById('cartModal'); if(m) m.style.display = 'flex'; }
      function closeCart(){ var m = document.getElementById('cartModal'); if(m) m.style.display = 'none'; }

      // expose for other scripts to call (fallback for add-to-cart behavior)
      try{ window.renderCart = renderCart; window.openCart = openCart; window.closeCart = closeCart; }catch(e){}
      // expose a remove helper so dynamically created buttons can call it directly
      try{ window.cartRemove = function(id){ try{ var c = loadCart(); if(c && c[id]){ delete c[id]; saveCart(c); renderCart(); } }catch(e){ console.error('cartRemove error', e); } }; }catch(e){}

      // delegate events inside cart modal
      // Robust helper for closest-from-event-target (handles text nodes/SVG children)
      function findClosestFromEventTarget(ev, selector){
        try{
          var t = ev.target;
          if(!t) return null;
          if(t.nodeType !== 1) t = t.parentElement;
          if(!t) return null;
          return (typeof t.closest === 'function') ? t.closest(selector) : null;
        }catch(e){ return null; }
      }

      document.addEventListener('click', function(ev){ var rem = findClosestFromEventTarget(ev, '.cart-remove'); if(rem){ var id = rem.getAttribute('data-id'); if(!id) return; var c = loadCart(); delete c[id]; saveCart(c); renderCart(); return; } var cl = findClosestFromEventTarget(ev, '#cartClose'); if(cl){ closeCart(); return; } });
      document.addEventListener('change', function(ev){ var q = findClosestFromEventTarget(ev, '.cart-qty'); if(q){ var id = q.getAttribute('data-id'); var nv = Math.max(1, parseInt(q.value)||1); var c = loadCart(); if(c[id]){ c[id].qty = nv; saveCart(c); renderCart(); } }
        var cb = findClosestFromEventTarget(ev, '.order-item-checkbox'); if(cb){ var id = cb.getAttribute('data-id'); var c = loadCart(); if(c[id]){ c[id].checked = !!cb.checked; saveCart(c); renderCart(); } }
      });

      // helper: show blinking login-warning then redirect to login.php after 5s
      window.showLoginBlinkAndRedirect = function(){ try{
        if(document.getElementById('loginBlink')) return;
        var el = document.createElement('div'); el.id = 'loginBlink'; el.textContent = 'Maaf.... Anda harus login dahulu ya..';
        el.style.position='fixed';
        // red background + white font per request, keep prominent drop shadow
        el.style.background='#dc2626'; el.style.color='#ffffff'; el.style.padding='12px 14px'; el.style.borderRadius='8px'; el.style.zIndex=2147483700; el.style.boxShadow='0 8px 30px rgba(0,0,0,0.18)'; el.style.fontWeight='800'; el.style.opacity='1';

        // Prefer to show next to the header search if present
        try{
          var search = document.querySelector('.header-search');
          if(search){
            var r = search.getBoundingClientRect();
            // place to the right of the search box, vertically centered relative to it
            var top = Math.max(8, Math.round(r.top + (r.height/2) - 20));
            var left = Math.min(window.innerWidth - 16, Math.round(r.right + 8));
            el.style.top = top + 'px';
            el.style.left = left + 'px';
          } else {
            // fallback top-right
            el.style.top = '16px';
            el.style.right = '16px';
          }
        }catch(e){ el.style.top = '16px'; el.style.right = '16px'; }

        document.body.appendChild(el);
        var visible = true; var iv = setInterval(function(){ visible = !visible; el.style.opacity = visible ? '1' : '0'; }, 420);
        setTimeout(function(){ clearInterval(iv); try{ el.remove(); }catch(e){} window.location = 'login.php'; }, 5000);
      }catch(e){ window.location = 'login.php'; } }

        // Show logout flash when redirected with ?logged_out=1
        window.showLogoutBlink = function(){
          try{
            if(document.getElementById('logoutBlink')) return;
            var el = document.createElement('div'); el.id = 'logoutBlink'; el.textContent = 'Anda telah logout dari akun Anda';
            // Use the same visual style as the login blink notification
            el.style.position='fixed'; el.style.background='#fffbeb'; el.style.color='#92400e'; el.style.padding='12px 14px'; el.style.borderRadius='8px'; el.style.zIndex=2147483700; el.style.boxShadow='0 8px 30px rgba(2,6,23,0.12)'; el.style.fontWeight='700'; el.style.opacity='1';
            // position next to header-search when available
            try{
              var search = document.querySelector('.header-search');
              if(search){
                var r = search.getBoundingClientRect();
                var top = Math.max(8, Math.round(r.top + (r.height/2) - 18));
                var left = Math.min(window.innerWidth - 16, Math.round(r.right + 8));
                el.style.top = top + 'px';
                el.style.left = left + 'px';
              } else {
                el.style.top = '16px'; el.style.right = '16px';
              }
            }catch(e){ el.style.top = '16px'; el.style.right = '16px'; }
            document.body.appendChild(el);
            var visible = true; var iv = setInterval(function(){ visible = !visible; el.style.opacity = visible ? '1' : '0'; }, 420);
            setTimeout(function(){ clearInterval(iv); try{ el.remove(); }catch(e){} }, 5000);
          }catch(e){}
        };

        // On load, if redirected with logged_out=1, show the flash and remove the query param
        document.addEventListener('DOMContentLoaded', function(){
          try{
            var params = new URLSearchParams(window.location.search);
            if(params.get('logged_out') === '1'){
              if(window.showLogoutBlink) window.showLogoutBlink();
              // remove query param to avoid re-showing on refresh
              try{ params.delete('logged_out'); var newq = params.toString(); var newUrl = window.location.pathname + (newq ? ('?' + newq) : '') + window.location.hash; history.replaceState(null,'', newUrl); }catch(e){}
            }
          }catch(e){}
        });

      // open modal when clicking cart anchor; if not logged in show blink+redirect
      document.addEventListener('DOMContentLoaded', function(){ var cartAnchor = document.getElementById('cartAnchor'); if(cartAnchor){ cartAnchor.addEventListener('click', function(ev){ ev.preventDefault(); if(!window.IS_LOGGED_IN){ showLoginBlinkAndRedirect(); return; } try{ openCart(); }catch(err){ console.error('openCart failed', err); try{ alert('Gagal membuka keranjang: ' + (err && err.message ? err.message : 'Terjadi kesalahan. Cek konsol.')); }catch(e){} } }); } var cartClose = document.getElementById('cartClose'); if(cartClose){ cartClose.addEventListener('click', closeCart); } var cartCheckout = document.getElementById('cartCheckout'); if(cartCheckout){ cartCheckout.addEventListener('click', function(ev){ ev.preventDefault(); var cart = loadCart(); var keys = Object.keys(cart); if(!keys.length){ alert('Keranjang kosong.'); return; } var f = document.createElement('form'); f.method='post'; f.action='checkout.php'; f.style.display='none'; try{ var inpCsrf = document.createElement('input'); inpCsrf.type='hidden'; inpCsrf.name = '_csrf'; inpCsrf.value = window.CSRF_TOKEN || ''; f.appendChild(inpCsrf); }catch(e){}
            // Only include items that are checked/included (default: included when undefined)
            var included = 0;
            keys.forEach(function(k){ var it = cart[k]; if(it && it.checked === false) return; var pi = document.createElement('input'); pi.type='hidden'; pi.name='place_ids[]'; pi.value = it.id; f.appendChild(pi); var q = document.createElement('input'); q.type='hidden'; q.name = 'qty[' + it.id + ']'; q.value = it.qty; f.appendChild(q); included++; });
            if(included === 0){ alert('Tidak ada item yang dipilih untuk checkout.'); return; }
            document.body.appendChild(f); f.submit(); }); }
        updateBadge(); });
    })();
    </script>
    <script>
    // Simple client-side cart stored in localStorage (namespaced per user via window.getCartKey)
    (function(){
      function loadCart(){ try{ var s = localStorage.getItem(window.getCartKey ? window.getCartKey() : 'pi_cart'); return s ? JSON.parse(s) : {}; }catch(e){ return {}; } }
      function saveCart(c){ try{ localStorage.setItem(window.getCartKey ? window.getCartKey() : 'pi_cart', JSON.stringify(c)); }catch(e){} updateCartBadge(); }
      function updateCartBadge(){
        var el = document.getElementById('cartCount'); if(!el) return;
        if(typeof window.IS_LOGGED_IN !== 'undefined' && !window.IS_LOGGED_IN){ el.textContent = 0; el.classList.add('zero'); return; }
        try{
          // If the page shows explicit selection checkboxes (checkout page), prefer that count
          var selBoxes = document.querySelectorAll && document.querySelectorAll('.order-item-checkbox:checked');
          if(selBoxes && selBoxes.length !== undefined && selBoxes.length > 0){ el.textContent = selBoxes.length; el.classList.toggle('zero', selBoxes.length === 0); return; }
        }catch(e){}
        try{
          // Otherwise count distinct selected items in the localStorage cart (checked != false)
          var cart = loadCart(); var count = 0; Object.keys(cart).forEach(function(k){ var it = cart[k]; if(it && it.checked === false) return; count++; });
          el.textContent = count; el.classList.toggle('zero', count === 0);
        }catch(e){ console.error('updateCartBadge error', e); }
      }
      function addToCart(id,name,price,qty,satuan){ if(!id) return; var cart = loadCart(); if(cart[id]){ cart[id].qty = parseInt(cart[id].qty) + parseInt(qty); } else { cart[id] = { id: id, name: name, price: parseInt(price)||0, qty: parseInt(qty)||1, satuan: (typeof satuan !== 'undefined' ? satuan : '') }; } saveCart(cart); try{ // update cart UI and open modal for better UX
        if(window.renderCart && typeof window.renderCart === 'function'){ try{ window.renderCart(); }catch(e){} }
        // Do not automatically open the cart modal after adding an item — keep UX passive.
        }catch(e){ console.error('addToCart fallback openCart error', e); } }

      // Delegate add-to-cart clicks (require login)
      document.addEventListener('click', function(ev){ var btn = ev.target.closest ? ev.target.closest('.add-cart') : null; if(!btn) return; ev.preventDefault(); if(typeof window.IS_LOGGED_IN !== 'undefined' && !window.IS_LOGGED_IN){ if(window.showLoginBlinkAndRedirect) return window.showLoginBlinkAndRedirect(); window.location='login.php'; return; } var id = btn.getAttribute('data-id'); var name = btn.getAttribute('data-name') || ''; var price = btn.getAttribute('data-price') || 0; var satuan = btn.getAttribute('data-satuan') || ''; var img = btn.getAttribute('data-image') || ''; var qtyEl = document.getElementById('qty-' + id); var qty = qtyEl ? Math.max(1, parseInt(qtyEl.value) || 1) : 1; addToCart(id,name,price,qty,satuan); // small feedback
        // POST to server via AJAX to keep session cart in sync
        try{ var fd = new FormData(); fd.append('_csrf', window.CSRF_TOKEN || ''); fd.append('action','add'); fd.append('id', id); fd.append('name', name); fd.append('price', price); fd.append('qty', qty); fd.append('image', img); fd.append('satuan', satuan);
            fetch('ajax_cart.php', { method: 'POST', credentials: 'same-origin', body: fd }).then(function(res){ return res.json(); }).then(function(json){ try{
              if(json && json.cart_count!==undefined){ var el = document.getElementById('cartCount'); if(el) el.textContent = json.cart_count; }
              // persist server-side cart to localStorage (keep tabs in sync)
              try{ if(json && json.cart){ try{ var key = window.getCartKey ? window.getCartKey() : 'pi_cart'; var existing = localStorage.getItem(key) ? JSON.parse(localStorage.getItem(key)) : {}; Object.keys(existing).forEach(function(k){ try{ if(existing[k] && typeof existing[k].checked !== 'undefined' && json.cart[k]) json.cart[k].checked = existing[k].checked; }catch(e){} }); }catch(e){} localStorage.setItem(window.getCartKey ? window.getCartKey() : 'pi_cart', JSON.stringify(json.cart)); } }catch(e){}
              // notify other windows/pages
              try{ window.dispatchEvent(new CustomEvent('pi_cart_updated', { detail: json })); }catch(e){}
            }catch(e){} }).catch(function(err){ console.error('AJAX addToCart error', err); });
        }catch(e){ console.error('addToCart ajax error', e); }
        // no visual text change on the add button to avoid transient labels
      });

      // Buy now: create POST form and submit cart contents to checkout.php
      var buyBtn = document.getElementById('buyNowBtn');
        if(buyBtn){ buyBtn.addEventListener('click', function(ev){ ev.preventDefault(); if(typeof window.IS_LOGGED_IN !== 'undefined' && !window.IS_LOGGED_IN){ if(window.showLoginBlinkAndRedirect) return window.showLoginBlinkAndRedirect(); window.location='login.php'; return; } var cart = loadCart(); var keys = Object.keys(cart); if(!keys.length) return alert('Keranjang Anda kosong. Silakan tambahkan wahana terlebih dahulu.'); var f = document.createElement('form'); f.method = 'post'; f.action = 'checkout.php'; f.style.display='none'; // CSRF token
          try{ var inpCsrf = document.createElement('input'); inpCsrf.type='hidden'; inpCsrf.name = '_csrf'; inpCsrf.value = window.CSRF_TOKEN || ''; f.appendChild(inpCsrf); }catch(e){}
          // Only include items that are checked/included (default included when undefined)
          var included = 0;
          keys.forEach(function(k){ var it = cart[k]; if(it && it.checked === false) return; var pi = document.createElement('input'); pi.type='hidden'; pi.name='place_ids[]'; pi.value = it.id; f.appendChild(pi); var q = document.createElement('input'); q.type='hidden'; q.name = 'qty[' + it.id + ']'; q.value = it.qty; f.appendChild(q); included++; });
          if(included === 0) return alert('Tidak ada item yang dipilih untuk checkout.');
          document.body.appendChild(f); f.submit(); }); }

      // Initialize badge on load
      document.addEventListener('DOMContentLoaded', updateCartBadge);
    })();
    </script>
