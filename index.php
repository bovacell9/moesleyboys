<?php 
require_once 'config.php';
// homepage is public; show personalized content when user is logged in

$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'user';
// detect admin preview mode (admin viewing as user)
$previewAsUser = (isset($_GET['as_user']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Dashboard - Pantai Istambul</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="site-wrapper">
  <div class="container">
    <?php include __DIR__ . '/header.php'; ?>

    <?php if(!empty($_SESSION['flash_welcome'])): ?>
      <div class="flash-welcome" role="status">
        <?php echo $_SESSION['flash_welcome']; ?>
        <button class="banner-close" aria-label="Tutup">✖</button>
      </div>
      <?php unset($_SESSION['flash_welcome']); ?>
    <?php endif; ?>

    <?php if($role !== 'admin' || $previewAsUser): ?>
    <section class="hero">
      <?php
        $displayName = htmlspecialchars(isset($_SESSION['fullname']) ? $_SESSION['fullname'] : 'Teman');
        $hour = intval(date('H'));
        if($hour >= 5 && $hour < 11){
          $salute = 'Selamat pagi';
        } elseif($hour >= 11 && $hour < 15){
          $salute = 'Selamat siang';
        } else {
          $salute = 'Selamat malam';
        }
      ?>
      <h1>Halo, <?php echo $displayName; ?> — <?php echo $salute; ?>!</h1>

      <div class="cheer-animation" aria-hidden="true">
        <span class="cheer-emoji" style="--i:0">🌞</span>
        <span class="cheer-emoji" style="--i:1">🏖️</span>
        <span class="cheer-emoji" style="--i:2">🏄‍♂️</span>
        <span class="cheer-emoji" style="--i:3">🎉</span>
      </div>

      <p class="lead">Semoga selalu diberi kesehatan, kebahagiaan, dan keselamatan. Semoga Anda dapat menikmati wahana di Obyek Wisata Istambul dengan penuh keceriaan.</p>
    </section>
    <?php else: ?>
    <section class="hero">
      <h1>Halo, <?php echo htmlspecialchars(isset($_SESSION['fullname']) ? $_SESSION['fullname'] : 'Teman'); ?> — Salam semangat selalu! 💪✨</h1>
      <div class="cheer-animation" aria-hidden="true">
        <span class="cheer-emoji" style="--i:0">🌞</span>
        <span class="cheer-emoji" style="--i:1">🏖️</span>
        <span class="cheer-emoji" style="--i:2">🏄‍♂️</span>
        <span class="cheer-emoji" style="--i:3">🎉</span>
      </div>
      <p class="lead">Semoga selalu diberi kesehatan, kelancaran, dan kebijaksanaan dalam mengelola Pantai Istambul — semoga semua usaha membawa keberkahan dan kebaikan bagi pengunjung serta tim.</p>
    </section>
    <?php endif; ?>

        <?php if($role !== 'admin' || $previewAsUser){
        $conn = db_connect();
        // mirror the user-facing destinations page: support simple search
        $q = isset($_GET['q']) ? trim($_GET['q']) : '';
        $result_count = 0;
        if($q !== ''){
          $like = '%' . mb_strtolower($q, 'UTF-8') . '%';
          $stmt = $conn->prepare('SELECT * FROM places WHERE LOWER(name) LIKE ? OR LOWER(category) LIKE ? OR LOWER(location) LIKE ? OR LOWER(description) LIKE ? ORDER BY id ASC');
          $stmt->bind_param('ssss', $like, $like, $like, $like);
          $stmt->execute();
          $res = $stmt->get_result();
          $result_count = $res ? $res->num_rows : 0;
        } else {
          $res = $conn->query('SELECT * FROM places ORDER BY id ASC');
          $result_count = $res ? $res->num_rows : 0;
        }
        ?>

        <?php if($q !== ''): ?>
          <p class="search-count">Menampilkan <?php echo intval($result_count); ?> hasil untuk "<?php echo htmlspecialchars($q); ?>"</p>
        <?php else: ?>
          <p class="search-count">Menampilkan semua destinasi (<?php echo intval($result_count); ?>)</p>
        <?php endif; ?>
        <!-- Removed 'Pemesanan' header and 'Kembali' back-button per request -->
        <?php if($res && $res->num_rows > 0): ?>
          <form method="post" action="checkout.php">
            <div class="card-grid">
            <?php while($p = $res->fetch_assoc()): ?>
              <div class="card">
                <?php
                  $imgRes = $conn->query('SELECT filename FROM place_images WHERE place_id = '.intval($p['id']).' ORDER BY id ASC LIMIT 1');
                  $img = ($imgRes && $imgRes->num_rows>0) ? $imgRes->fetch_assoc()['filename'] : null;
                ?>
                <?php if($img): ?>
                  <img src="serve_image.php?file=<?php echo urlencode($img); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" class="place-thumb" data-place-id="<?php echo intval($p['id']); ?>">
                  <div class="thumb-controls" style="text-align:center;margin-top:6px">
                    <button type="button" class="thumb-left" data-place-id="<?php echo intval($p['id']); ?>" aria-label="Lihat foto sebelumnya" style="margin-right:8px;padding:4px 8px;border-radius:6px">&lt;</button>
                    <button type="button" class="thumb-right" data-place-id="<?php echo intval($p['id']); ?>" aria-label="Lihat foto berikutnya" style="padding:4px 8px;border-radius:6px">&gt;</button>
                  </div>
                <?php endif; ?>
                <div style="display:block;font-weight:800;margin-bottom:6px"><strong><?php echo htmlspecialchars($p['name']); ?></strong></div>
                <p><?php echo nl2br(htmlspecialchars($p['description'])); ?></p>
                <div class="meta">Harga : Rp <?php echo number_format($p['price'],0,',','.'); ?><?php echo (isset($p['satuan']) && $p['satuan']!=='') ? ' / ' . htmlspecialchars($p['satuan']) : ''; ?></div>
                <div class="meta location">Lokasi : <?php echo htmlspecialchars($p['location']); ?></div>
                <div class="cart-action">
                  <div style="display:flex;align-items:center;gap:8px">
                    <label for="qty-<?php echo $p['id']; ?>" style="font-weight:700;">Jumlah</label>
                    <div class="home-qty-wrap" data-id="<?php echo $p['id']; ?>">
                      <button type="button" class="home-qty-decr" data-id="<?php echo $p['id']; ?>" aria-label="Kurangi jumlah" title="Kurangi">−</button>
                      <input type="number" id="qty-<?php echo $p['id']; ?>" name="qty[<?php echo $p['id']; ?>]" value="1" min="1" class="home-qty-input">
                      <button type="button" class="home-qty-incr" data-id="<?php echo $p['id']; ?>" aria-label="Tambah jumlah" title="Tambah">+</button>
                    </div>
                    <button type="button" class="add-cart" data-id="<?php echo $p['id']; ?>" data-name="<?php echo htmlspecialchars(addslashes($p['name'])); ?>" data-price="<?php echo intval($p['price']); ?>" data-satuan="<?php echo isset($p['satuan']) ? htmlspecialchars($p['satuan']) : ''; ?>" data-image="<?php echo $img ? htmlspecialchars($img) : ''; ?>" aria-label="Masukkan ke keranjang">🛒</button>
                  </div>
                </div>
              </div>
            <?php endwhile; ?>
            </div>
            <div style="margin-top:16px">
              <button type="submit">Lanjut ke Pembayaran</button>
            </div>
          </form>
        <?php else: ?>
          <p class="muted">Belum ada destinasi yang dipublikasikan.</p>
        <?php endif; $conn->close(); }
    ?>
  </div>
</div>
<script>
// Inline per-card photo left/right controls for homepage
(function(){
  var cardImages = {}; // cache place_id -> array of filenames
  var cardIndex = {}; // current index per place
  function ensureImages(placeId){
    return new Promise(function(resolve,reject){
      if(cardImages[placeId]) return resolve(cardImages[placeId]);
      fetch('get_place_images.php?place_id=' + encodeURIComponent(placeId)).then(function(res){ return res.json(); }).then(function(arr){ cardImages[placeId] = Array.isArray(arr) ? arr : []; cardIndex[placeId] = 0; resolve(cardImages[placeId]); }).catch(reject);
    });
  }

  // Animate swapping of the thumbnail image: preload new image, animate out, swap src, animate in
  function animateSwap(imgEl, newSrc, dir){
    if(!imgEl) return;
    imgEl.classList.add('transitioning');
    var outClass = dir === 'left' ? 'out-left' : 'out-right';
    var inClass = dir === 'left' ? 'in-left' : 'in-right';

    // start outgoing animation
    imgEl.classList.add(outClass);

    // preload new image so swap is seamless
    var tmp = new Image();
    tmp.onload = function(){
      // when out transition finishes, swap the image and animate in
      var onEnd = function(){
        imgEl.removeEventListener('transitionend', onEnd);
        imgEl.src = newSrc;
        imgEl.classList.remove(outClass);
        // set in-class as starting offset, then remove it to animate to normal
        imgEl.classList.add(inClass);
        requestAnimationFrame(function(){
          requestAnimationFrame(function(){
            imgEl.classList.remove(inClass);
            // cleanup after in-transition
            var cleanup = function(){ imgEl.removeEventListener('transitionend', cleanup); imgEl.classList.remove('transitioning'); };
            imgEl.addEventListener('transitionend', cleanup, {once:true});
          });
        });
      };
      imgEl.addEventListener('transitionend', onEnd, {once:true});
    };
    tmp.onerror = function(){
      console.error('Failed to preload image', newSrc);
      imgEl.classList.remove(outClass);
      imgEl.classList.remove('transitioning');
      alert('Gagal memuat foto baru.');
    };
    tmp.src = newSrc;
  }

  function updateImg(placeId, idx, dir){
    var imgs = cardImages[placeId] || [];
    if(!imgs.length) return;
    idx = ((idx % imgs.length) + imgs.length) % imgs.length;
    cardIndex[placeId] = idx;
    var imgEl = document.querySelector('img.place-thumb[data-place-id="' + placeId + '"]');
    if(!imgEl) return;
    var newSrc = 'serve_image.php?file=' + encodeURIComponent(imgs[idx]);
    animateSwap(imgEl, newSrc, dir || 'right');
  }

  document.addEventListener('click', function(ev){
    var left = ev.target.closest ? ev.target.closest('.thumb-left') : null;
    var right = ev.target.closest ? ev.target.closest('.thumb-right') : null;
    if(!left && !right) return;
    ev.preventDefault();
    var btn = left || right; var pid = btn.getAttribute('data-place-id'); if(!pid) return;
    ensureImages(pid).then(function(imgs){ if(!imgs.length) return alert('Tidak ada foto tambahan.'); var cur = typeof cardIndex[pid] === 'number' ? cardIndex[pid] : 0; if(left) cur = cur - 1; else cur = cur + 1; updateImg(pid, cur, left ? 'left' : 'right'); }).catch(function(err){ console.error('fetch images failed', err); alert('Gagal memuat daftar foto.'); });
  });
})();
</script>
<script>
// Homepage qty + / - handler (delegated)
(function(){
  document.addEventListener('click', function(ev){
    var decr = ev.target.closest && ev.target.closest('.home-qty-decr');
    var incr = ev.target.closest && ev.target.closest('.home-qty-incr');
    if(!decr && !incr) return;
    ev.preventDefault();
    var id = (decr && decr.getAttribute('data-id')) || (incr && incr.getAttribute('data-id'));
    if(!id) return;
    var input = document.getElementById('qty-' + id);
    if(!input) return;
    var cur = Math.max(1, parseInt(input.value || '1', 10));
    if(decr){ cur = Math.max(1, cur - 1); }
    if(incr){ cur = Math.max(1, cur + 1); }
    input.value = cur;
    try{ input.dispatchEvent(new Event('change', { bubbles: true })); }catch(e){}
  });
})();
</script>
</body>
</html>