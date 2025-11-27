<?php
require_once 'config.php';

// If user attempted to POST checkout but is not logged in, persist the POST
// payload in session and redirect to login so we can restore it after auth.
if($_SERVER['REQUEST_METHOD'] === 'POST' && !is_logged_in()){
    $_SESSION['pending_checkout'] = $_POST;
    header('Location: login.php?next=checkout.php');
    exit;
}

require_login();

$user_id = $_SESSION['user_id'];

// Create orders table if not exists
$conn = db_connect();
$conn->query("CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    items TEXT NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    payment_method VARCHAR(50),
    proof_filename VARCHAR(255),
    status ENUM('pending','waiting_verification','verified') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;");

// Support restoring pending checkout stored in session (after login)
$request_data = array();
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $request_data = $_POST;
} else if(isset($_SESSION['pending_checkout']) && is_array($_SESSION['pending_checkout'])){
    $request_data = $_SESSION['pending_checkout'];
    // consume it once
    unset($_SESSION['pending_checkout']);
}

$place_ids = array();
$qtys = array();
if(!empty($request_data)){
    $place_ids = isset($request_data['place_ids']) ? $request_data['place_ids'] : array();
    $qtys = isset($request_data['qty']) ? $request_data['qty'] : array();
}

// fetch place details
$items = array();
$total = 0;
if(!empty($place_ids)){
    $in = implode(',', array_map('intval', $place_ids));
    $sql = "SELECT id, name, price, satuan, image FROM places WHERE id IN ($in)";
    $q = $conn->query($sql);
    if($q === false){
      // First attempt failed (possible missing `image` column or other schema issue).
      // Try a safe fallback without selecting image so the page can still work.
      error_log('checkout.php primary SQL error: ' . $conn->error . ' -- SQL: ' . $sql);
      $fallback_sql = "SELECT id, name, price, satuan FROM places WHERE id IN ($in)";
      $q = $conn->query($fallback_sql);
      if($q === false){
        // fallback also failed: surface a friendly error and log details
        $error = 'Terjadi kesalahan saat mengambil data obyek wisata.';
        error_log('checkout.php fallback SQL error: ' . $conn->error . ' -- SQL: ' . $fallback_sql);
      } else {
        while($r = $q->fetch_assoc()){
          // ensure image key exists (fallback)
          if(!isset($r['image'])) $r['image'] = '';
          $id = $r['id'];
          $qty = isset($qtys[$id]) ? max(1,intval($qtys[$id])) : 1;
          $lineTotal = $qty * floatval($r['price']);
          $items[] = array('id'=>$id,'name'=>$r['name'],'price'=>$r['price'],'qty'=>$qty,'line'=>$lineTotal,'satuan'=>isset($r['satuan'])?$r['satuan']:'','image'=>isset($r['image'])?$r['image']:'');
          $total += $lineTotal;
        }
      }
    } else {
      while($r = $q->fetch_assoc()){
        $id = $r['id'];
        $qty = isset($qtys[$id]) ? max(1,intval($qtys[$id])) : 1;
        $lineTotal = $qty * floatval($r['price']);
      $items[] = array('id'=>$id,'name'=>$r['name'],'price'=>$r['price'],'qty'=>$qty,'line'=>$lineTotal,'satuan'=>isset($r['satuan'])?$r['satuan']:'','image'=>isset($r['image'])?$r['image']:'');
        $total += $lineTotal;
      }
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Checkout - Pantai Istambul</title>
  <link rel="stylesheet" href="styles.css">
  <script src="scripts.js" defer></script>
</head>
<body>
<div class="site-wrapper"><div class="container checkout-wide">
  <div class="site-header" style="display:flex;align-items:center;justify-content:space-between;gap:12px">
    <div style="display:flex;align-items:center;gap:12px">
      <div class="brand" style="display:flex;align-items:center;gap:8px"><div class="logo">PI</div><div class="title">Checkout</div></div>
    </div>
    <nav style="margin-left:auto">
      <a href="index.php" class="nav-btn">Beranda</a>
    </nav>
  </div>

  <h2>Ringkasan Pesanan</h2>
  <?php if(!empty($error)) echo '<p class="error">'.$error.'</p>'; ?>
  <?php if(!empty($items)): ?>
    <div class="order-list" style="padding:8px 12px 120px;display:flex;flex-direction:column;gap:12px;">
      <?php foreach($items as $it): ?>
        <div class="order-item" style="display:flex;gap:12px;align-items:center;padding:10px;border:1px solid #eef2f5;border-radius:8px;background:#fff">
          <div style="flex:0 0 72px;height:72px;display:flex;align-items:center;justify-content:center;background:#f8fafc;border-radius:6px">
            <img src="serve_image.php?file=<?php echo urlencode(isset($it['image']) ? $it['image'] : ''); ?>" alt="" style="max-width:64px;max-height:64px;object-fit:cover;border-radius:6px" onerror="this.src='icons/icon tempat.png'">
          </div>
          <div style="flex:1;min-width:0">
            <div style="font-weight:800;margin-bottom:6px"><?php echo htmlspecialchars($it['name']); ?></div>
            <div style="color:#666;font-size:13px">Harga: Rp <?php echo number_format($it['price'],0,',','.'); ?> <?php $unit = isset($it['satuan']) && $it['satuan'] !== '' ? ' / ' . htmlspecialchars($it['satuan']) : ''; echo $unit; ?></div>
          </div>
          <div style="display:flex;flex-direction:column;align-items:flex-end;gap:6px">
            <div style="font-weight:700">Qty: <?php echo intval($it['qty']); ?></div>
            <div style="color:#111;font-weight:800">Subtotal: Rp <?php echo number_format($it['line'],0,',','.'); ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="helper total-helper" style="text-align:right;font-size:18px;margin-top:8px">Total: <strong>Rp <?php echo number_format($total,0,',','.'); ?></strong></p>

    <form method="post" action="upload_proof.php" id="checkoutForm">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="items_json" value="<?php echo htmlspecialchars(json_encode($items), ENT_QUOTES); ?>">
      <input type="hidden" name="total" value="<?php echo $total; ?>">

      <label>Pilih Cara Pembayaran</label>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;align-items:start;margin-top:8px">
        <div style="display:flex;flex-direction:column;align-items:flex-start;">
          <label style="margin-bottom:8px"><input type="radio" name="method" value="COD" checked> Bayar di Tempat</label>
          <div style="margin-top:8px">
            <button type="button" class="btn" onclick="try{history.back();}catch(e){}; setTimeout(function(){ location.href='cart_page.php'; },150);">Kembali</button>
          </div>
        </div>
        <div style="display:flex;flex-direction:column;align-items:flex-start;">
          <label style="margin-bottom:8px"><input type="radio" name="method" value="TRANSFER"> Transfer</label>
          <div id="bankOptions" style="margin-top:6px; display:none;">
            <label>Pilih Metode Transfer</label>
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
              <label><input type="radio" name="bank" value="BRI"> <img src="icons/bri.png" alt="BRI" class="payment-icon"> BRI</label>
              <label><input type="radio" name="bank" value="BCA"> <img src="icons/bca.png" alt="BCA" class="payment-icon"> BCA</label>
              <label><input type="radio" name="bank" value="BNI"> <img src="icons/bni.png" alt="BNI" class="payment-icon"> BNI</label>
              <label><input type="radio" name="bank" value="BSI"> <img src="icons/bsi.png" alt="BSI" class="payment-icon"> BSI</label>
              <label><input type="radio" name="bank" value="DANA"> <img src="icons/dana.png" alt="DANA" class="payment-icon"> DANA</label>
              <label><input type="radio" name="bank" value="SHPAY"> <img src="icons/shopeepay.png" alt="ShopeePay" class="payment-icon"> ShopeePay</label>
            </div>
            <div class="helper">Setelah memilih transfer, lanjutkan untuk mengunggah bukti pembayaran.</div>
          </div>
          <div style="margin-top:8px;margin-left:auto">
            <button type="submit">Lanjutkan</button>
          </div>
        </div>
      </div>
    </form>

    <script>
      (function(){
        var form = document.getElementById('checkoutForm');
        var bankOptions = document.getElementById('bankOptions');
        var methodRadios = form.querySelectorAll('input[name="method"]');

        function updateVisibility(){
          var sel = form.querySelector('input[name="method"]:checked').value;
          if(sel === 'TRANSFER'){
            bankOptions.style.display = 'block';
            var banks = bankOptions.querySelectorAll('input[name="bank"]');
            banks.forEach(function(b){ b.required = true; });
            // attach a one-time submit handler to set method to selected bank
            form.addEventListener('submit', function pre(e){
              var bankSel = bankOptions.querySelector('input[name="bank"]:checked');
              if(!bankSel){
                e.preventDefault(); alert('Pilih metode transfer.');
                return false;
              }
              // remove any existing hidden method fields we appended
              var existing = form.querySelectorAll('input[type="hidden"][name="method_override"]');
              existing.forEach(function(x){ x.parentNode.removeChild(x); });
              var inp = document.createElement('input'); inp.type='hidden'; inp.name='method_override'; inp.value = bankSel.value; form.appendChild(inp);
              // let server check method_override if present
              form.removeEventListener('submit', pre);
            });
          } else {
            bankOptions.style.display = 'none';
            var banks = bankOptions.querySelectorAll('input[name="bank"]');
            banks.forEach(function(b){ b.required = false; });
            var extras = form.querySelectorAll('input[type="hidden"][name="method_override"]');
            extras.forEach(function(x){ x.parentNode.removeChild(x); });
          }
        }

        methodRadios.forEach(function(r){ r.addEventListener('change', updateVisibility); });
        updateVisibility();
      })();
    </script>
    <script>
      (function(){
        var form = document.getElementById('checkoutForm');
        if(!form) return;
        var itemsInput = form.querySelector('input[name="items_json"]');
        var totalInput = form.querySelector('input[name="total"]');
        // Only run the interactive "choose items" logic if there are checkboxes
        // rendered on this page (some templates reuse this script). If there
        // are no `.order-item-checkbox` elements, keep server-provided
        // `items_json` as-is.
        var checkboxes = Array.prototype.slice.call(document.querySelectorAll('.order-item-checkbox'));
        if(!checkboxes || checkboxes.length === 0) return;
        var originalItems = [];
        try{ originalItems = JSON.parse(itemsInput.value || '[]'); }catch(e){ originalItems = []; }

        function recompute(){
          var selected = [];
          var total = 0;
          checkboxes.forEach(function(cb){
            if(cb.checked){
              var id = parseInt(cb.getAttribute('data-id'),10);
              var it = originalItems.find(function(x){ return parseInt(x.id,10) === id; });
              if(it){ selected.push(it); total += parseFloat(it.line || (it.price * it.qty) || 0); }
            }
          });
          itemsInput.value = JSON.stringify(selected);
          totalInput.value = total.toFixed(2);
          // update visible total element
          var helper = document.querySelector('.helper.total-helper');
          if(helper){
            helper.innerHTML = 'Total: <strong>Rp ' + (new Intl.NumberFormat('id-ID').format(total)) + '</strong>';
          }
        }

        checkboxes.forEach(function(cb){ cb.addEventListener('change', recompute); });
        form.addEventListener('submit', function(e){ recompute(); if((JSON.parse(itemsInput.value||'[]')).length===0){ e.preventDefault(); alert('Pilih minimal satu item untuk dilanjutkan.'); } });
        recompute();
      })();
    </script>
  <?php endif; ?>
</div></div>
</body>
</html>
