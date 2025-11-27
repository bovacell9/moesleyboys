<?php
require_once 'config.php';
require_login();
$cart = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : [];
$db = db_connect();
// ensure each cart item has an 'image' value; if missing, try to fetch from place_images
foreach($cart as $k => $ci){
  if(empty($ci['image'])){
    $pid = intval($ci['id']);
    if($pid > 0){
      $q = $db->query('SELECT filename FROM place_images WHERE place_id = '. $pid . ' ORDER BY id ASC LIMIT 1');
      if($q && $q->num_rows){ $row = $q->fetch_assoc(); $cart[$k]['image'] = $row['filename']; $_SESSION['cart'][$k]['image'] = $row['filename']; }
    }
  }
}
// close temporary connection
$db->close();
$total = 0.0; foreach($cart as $c){ $total += floatval($c['price']) * intval($c['qty']); }
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Keranjang Belanja - Pantai Istambul</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<div class="container" style="max-width:1100px;margin:28px auto">
  <h2>Keranjang Belanja</h2>
  <div class="cart-header-row">
    <div class="cart-subtitle">Daftar list keranjang belanja</div>
    <div class="cart-meta"><!-- placeholder for future summary (count/total) --></div>
  </div>
  <?php if(empty($cart)): ?>
    <p class="muted">Keranjang Anda kosong.</p>
  <?php else: ?>
    <div id="cartList" style="display:flex;flex-direction:column;gap:12px;padding-bottom:140px">
      <?php foreach($cart as $item): ?>
        <div class="cart-row" data-id="<?php echo intval($item['id']); ?>" style="display:flex;align-items:center;gap:12px;padding:10px;border:1px solid #eef2f5;border-radius:8px">
          <div style="flex:0 0 120px;display:flex;align-items:center;gap:8px">
            <input type="checkbox" class="order-item-checkbox" data-id="<?php echo intval($item['id']); ?>" aria-label="Pilih item untuk checkout" <?php echo (isset($item['checked']) && $item['checked'] === true) ? 'checked' : ''; ?>>
            <img src="<?php echo ($item['image']? 'serve_image.php?file='.urlencode($item['image']): 'icons/icon tempat.png'); ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:6px">
          </div>
          <div style="flex:1">
            <div class="cart-item-name" style="font-weight:800"><?php echo htmlspecialchars($item['name']); ?></div>
            <div class="muted" style="font-size:13px">Harga: Rp <?php echo number_format($item['price'],0,',','.'); ?><?php echo ($item['satuan'] ? ' / '.htmlspecialchars($item['satuan']) : ''); ?></div>
          </div>
          <div style="display:flex;align-items:center;gap:6px">
            <button type="button" class="qty-decr" data-id="<?php echo intval($item['id']); ?>" aria-label="Kurangi jumlah" style="background:transparent;border:none;color:#000;font-weight:700;padding:6px;cursor:pointer;font-size:18px;line-height:1">−</button>
            <input type="number" class="qty-input" value="<?php echo intval($item['qty']); ?>" min="1" data-id="<?php echo intval($item['id']); ?>" style="width:64px;text-align:center;padding:6px;border-radius:6px;border:1px solid #e6e9ef">
            <button type="button" class="qty-incr" data-id="<?php echo intval($item['id']); ?>" aria-label="Tambah jumlah" style="background:transparent;border:none;color:#000;font-weight:700;padding:6px;cursor:pointer;font-size:18px;line-height:1">+</button>
          </div>
          <div style="width:140px;text-align:right">
            <div class="muted">Subtotal</div>
            <div class="item-subtotal" data-id="<?php echo intval($item['id']); ?>" data-price="<?php echo htmlspecialchars($item['price']); ?>" style="font-weight:800">Rp <?php echo number_format($item['price'] * $item['qty'],0,',','.'); ?></div>
          </div>
          <div style="flex:0 0 60px;text-align:right">
            <button type="button" class="remove-item" data-id="<?php echo intval($item['id']); ?>" aria-label="Hapus item" title="Hapus" style="background:#ef4444;color:#fff;border:none;padding:6px;border-radius:6px;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 2px 6px rgba(14,21,30,0.12)">
              <!-- Trash icon -->
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div id="cartFooter" style="position:sticky;bottom:calc(12px + 2cm);background:#fff;padding:12px;border-radius:8px;margin-top:12px;box-shadow:0 -6px 24px rgba(2,6,23,0.06);display:flex;justify-content:space-between;align-items:center;z-index:2147483900;position:relative">
      <div style="font-weight:700">Total: Rp <span id="cartTotalVal"><?php echo number_format($total,0,',','.'); ?></span></div>
      <div><form method="post" action="checkout.php" id="cartCheckoutForm"><?php echo csrf_field(); ?><input type="hidden" name="place_ids[]" id="checkout_ids_input"><button type="submit" class="nav-btn cta" style="position:relative;z-index:2147483910;">Checkout</button></form></div>
    </div>
  <?php endif; ?>
</div>
<script>
(function(){
  function ajax(params, cb){
    var fd = new FormData(); for(var k in params){ fd.append(k, params[k]); }
    fetch('ajax_cart.php', { method: 'POST', credentials: 'same-origin', body: fd }).then(function(r){ return r.json(); }).then(function(j){ cb && cb(null,j); }).catch(function(e){ cb && cb(e); });
  }

  function formatRp(v){ return 'Rp ' + new Intl.NumberFormat('id-ID').format(v); }

  // Robust helper: sometimes ev.target can be a text node or child node.
  // Use this to reliably find closest matching ancestor element.
  function findClosestFromEventTarget(ev, selector){
    try{
      var t = ev.target;
      if(!t) return null;
      // If the target is not an Element (e.g., text node), use its parentElement
      if(t.nodeType !== 1) t = t.parentElement;
      if(!t) return null;
      return (typeof t.closest === 'function') ? t.closest(selector) : null;
    }catch(e){ return null; }
  }
  function updateTotals(cart){ var total = 0; for(var id in cart){ var it = cart[id]; total += (parseFloat(it.price)||0) * (parseInt(it.qty)||0); } var el = document.getElementById('cartTotalVal'); if(el) el.textContent = new Intl.NumberFormat('id-ID').format(total); }

  // Rebuild cart list DOM from a cart object (server/localStorage format: { id: {id,name,price,qty,image,satuan}, ... })
  function rebuildCartFrom(cartObj){
    try{
      var list = document.getElementById('cartList');
      if(!list) return;
      var map = {};
      if(Array.isArray(cartObj)){
        cartObj.forEach(function(it){ map[it.id] = it; });
      } else if(cartObj && typeof cartObj === 'object'){
        map = cartObj;
      }
      list.innerHTML = '';
      Object.keys(map).forEach(function(k){ var item = map[k]; if(!item) return; var id = item.id || k; var qty = parseInt(item.qty)||1; var price = parseFloat(item.price)||0;
        var row = document.createElement('div'); row.className = 'cart-row'; row.setAttribute('data-id', id); row.style.display='flex'; row.style.alignItems='center'; row.style.gap='12px'; row.style.padding='10px'; row.style.border='1px solid #eef2f5'; row.style.borderRadius='8px';
        // left: checkbox + thumbnail
        var imgWrap = document.createElement('div'); imgWrap.style.flex='0 0 120px'; imgWrap.style.display='flex'; imgWrap.style.alignItems='center'; imgWrap.style.gap='8px';
        var chk = document.createElement('input'); chk.type = 'checkbox'; chk.className = 'order-item-checkbox'; chk.setAttribute('data-id', id); chk.checked = !!item.checked; chk.style.marginRight = '8px';
        var img = document.createElement('img'); img.src = item.image ? ('serve_image.php?file=' + encodeURIComponent(item.image)) : 'icons/icon tempat.png'; img.style.width='60px'; img.style.height='60px'; img.style.objectFit='cover'; img.style.borderRadius='6px';
        imgWrap.appendChild(chk); imgWrap.appendChild(img);
        var mid = document.createElement('div'); mid.style.flex='1'; var title = document.createElement('div'); title.className='cart-item-name'; title.style.fontWeight='800'; title.textContent = item.name || ('#'+id); var muted = document.createElement('div'); muted.className='muted'; muted.style.fontSize='13px'; var unit = item.satuan ? (' / ' + item.satuan) : ''; muted.textContent = 'Harga: Rp ' + (price.toLocaleString()) + unit; mid.appendChild(title); mid.appendChild(muted);
        var qtyWrap = document.createElement('div'); qtyWrap.style.display='flex'; qtyWrap.style.alignItems='center'; qtyWrap.style.gap='6px'; var decr = document.createElement('button'); decr.type = 'button'; decr.className='qty-decr'; decr.setAttribute('data-id', id); decr.style.background='transparent'; decr.style.border='none'; decr.style.color='#000'; decr.style.fontWeight='700'; decr.style.padding='6px'; decr.style.cursor='pointer'; decr.style.fontSize='18px'; decr.style.lineHeight='1'; decr.textContent='−'; var inp = document.createElement('input'); inp.type='number'; inp.className='qty-input'; inp.setAttribute('data-id', id); inp.value = qty; inp.min = 1; inp.style.width='64px'; inp.style.textAlign='center'; inp.style.padding='6px'; inp.style.borderRadius='6px'; inp.style.border='1px solid #e6e9ef'; var incr = document.createElement('button'); incr.type = 'button'; incr.className='qty-incr'; incr.setAttribute('data-id', id); incr.style.background='transparent'; incr.style.border='none'; incr.style.color='#000'; incr.style.fontWeight='700'; incr.style.padding='6px'; incr.style.cursor='pointer'; incr.style.fontSize='18px'; incr.style.lineHeight='1'; incr.textContent='+'; qtyWrap.appendChild(decr); qtyWrap.appendChild(inp); qtyWrap.appendChild(incr);
        var subWrap = document.createElement('div'); subWrap.style.width='140px'; subWrap.style.textAlign='right'; var subLabel = document.createElement('div'); subLabel.className='muted'; subLabel.textContent='Subtotal'; var subVal = document.createElement('div'); subVal.className='item-subtotal'; subVal.setAttribute('data-id', id); subVal.setAttribute('data-price', String(price)); subVal.style.fontWeight='800'; subVal.textContent = formatRp(price * qty); subWrap.appendChild(subLabel); subWrap.appendChild(subVal);
        var remWrap = document.createElement('div'); remWrap.style.flex='0 0 60px'; remWrap.style.textAlign='right'; var remBtn = document.createElement('button'); remBtn.type = 'button'; remBtn.className='remove-item'; remBtn.setAttribute('data-id', id); remBtn.setAttribute('aria-label','Hapus item'); remBtn.title='Hapus'; remBtn.style.background='#ef4444'; remBtn.style.color='#fff'; remBtn.style.border='none'; remBtn.style.padding='6px'; remBtn.style.borderRadius='6px'; remBtn.style.width='36px'; remBtn.style.height='36px'; remBtn.style.display='inline-flex'; remBtn.style.alignItems='center'; remBtn.style.justifyContent='center'; remBtn.style.cursor='pointer'; remBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>';
        remWrap.appendChild(remBtn);
        row.appendChild(imgWrap); row.appendChild(mid); row.appendChild(qtyWrap); row.appendChild(subWrap); row.appendChild(remWrap);
        list.appendChild(row);
      });
      try{ var totalMap = {}; Object.keys(map).forEach(function(k){ totalMap[k] = map[k]; }); updateTotals(totalMap); }catch(e){}
      try{ var el = document.getElementById('cartCount'); if(el) el.textContent = Object.keys(map).length; }catch(e){}
      try{ if(typeof attachQtyButtons === 'function') attachQtyButtons(); }catch(e){}
    }catch(e){ console.error('rebuildCartFrom error', e); }
  }

  // Remove item helper: shows confirm then calls server and updates DOM/localStorage
  function removeItem(id, name){
    try{
      showConfirmDelete(name || 'item ini', function(yes){
        if(!yes) return;
        ajax({ _csrf: window.CSRF_TOKEN, action: 'remove', id: id }, function(err,res){
          if(!err && res && res.success){
            var row = document.querySelector('.cart-row[data-id="'+id+'"]');
            if(row) row.parentNode.removeChild(row);
            try{
              if(document.getElementById('cartList')){
                try{ recalcCartPageTotal(); }catch(e){}
              } else {
                try{ updateTotals(res.cart); }catch(e){}
              }
            }catch(e){}
            try{
              if(res && typeof res.cart_count !== 'undefined'){ var el = document.getElementById('cartCount'); if(el) el.textContent = res.cart_count; }
              if(window.updateCartBadge && typeof window.updateCartBadge === 'function'){ try{ window.updateCartBadge(); }catch(e){} }
              if(window.updateBadge && typeof window.updateBadge === 'function'){ try{ window.updateBadge(); }catch(e){} }
              try{
                if(window.getCartKey && res && res.cart){
                  try{
                    var key = window.getCartKey ? window.getCartKey() : 'pi_cart';
                    var existing = localStorage.getItem(key) ? JSON.parse(localStorage.getItem(key)) : {};
                    Object.keys(existing).forEach(function(k){ try{ if(existing[k] && typeof existing[k].checked !== 'undefined' && res.cart[k]) res.cart[k].checked = existing[k].checked; }catch(e){} });
                  }catch(e){}
                  localStorage.setItem(window.getCartKey(), JSON.stringify(res.cart));
                  window.dispatchEvent(new CustomEvent('pi_cart_updated', { detail: res }));
                }
              }catch(e){}
            }catch(e){}
          }
        });
      });
    }catch(e){ console.error('removeItem error', e); }
  }

  // Ensure + / - buttons behave reliably: set type=button and attach explicit handlers
  function attachQtyButtons(){
    try{
      // Ensure buttons are type=button so they never submit forms; delegated handler will handle clicks
      document.querySelectorAll('.qty-decr, .qty-incr').forEach(function(btn){ try{ btn.setAttribute('type','button'); }catch(e){} });
      // also ensure direct handlers are attached for existing buttons
      try{ if(typeof attachDirectQtyHandlers === 'function') attachDirectQtyHandlers(); }catch(e){}
    }catch(e){ console.error('attachQtyButtons error', e); }
  }

  // Show a small confirmation dialog for deleting an item with its name inserted.
  function showConfirmDelete(itemName, cb){
    try{
      var modal = document.getElementById('confirmDeleteModal');
      var msg = document.getElementById('confirmDeleteMessage');
      if(!modal || !msg) {
        // fallback to native confirm
        var ok = confirm('Apakah anda benar ingin menghapus "' + itemName + '" dari daftar keranjang belanja?');
        cb && cb(ok);
        return;
      }
      msg.textContent = 'Apakah anda benar ingin menghapus "' + itemName + '" dari daftar keranjang belanja?';
      modal.style.display = 'flex';
      var yes = document.getElementById('confirmDeleteYes');
      var no = document.getElementById('confirmDeleteNo');
      function cleanup(){ try{ yes.removeEventListener('click', onYes); no.removeEventListener('click', onNo); }catch(e){} modal.style.display = 'none'; }
      function onYes(){ cleanup(); cb && cb(true); }
      function onNo(){ cleanup(); cb && cb(false); }
      yes.addEventListener('click', onYes);
      no.addEventListener('click', onNo);
      // focus the cancel button for safety
      try{ no.focus(); }catch(e){}
    }catch(e){ console.error('showConfirmDelete error', e); cb && cb(false); }
  }

  // Single delegated click handler for +, -, remove
  document.addEventListener('click', function(ev){
    var decr = findClosestFromEventTarget(ev, '.qty-decr');
    if(decr){
      var row = (decr.closest && decr.closest('.cart-row')) || document.querySelector('.cart-row[data-id="' + (decr.getAttribute('data-id')||'') + '"]');
      if(!row) return;
      var inp = row.querySelector && row.querySelector('.qty-input');
      if(!inp) return;
      var nv = Math.max(1, (parseInt(inp.value, 10)||1) - 1);
      inp.value = nv;
      
      var id = row.getAttribute('data-id') || decr.getAttribute('data-id');
      // update subtotal and total immediately for snappy UI
      try{ var sub = row.querySelector('.item-subtotal'); if(sub){ var price = parseFloat(sub.getAttribute('data-price'))||0; sub.textContent = formatRp(price * nv); } }catch(e){}
      try{ recalcCartPageTotal(); }catch(e){}
      // persist change to server (background)
      ajax({ _csrf: window.CSRF_TOKEN, action: 'update', id: id, qty: nv }, function(err,res){ if(!err && res && res.success){ try{ if(!document.getElementById('cartList')){ try{ updateTotals(res.cart); }catch(e){} } }catch(e){} try{ // update header badge if provided
        if(res && typeof res.cart_count !== 'undefined'){ var el = document.getElementById('cartCount'); if(el) el.textContent = res.cart_count; }
          }catch(e){} } });
      return;
    }

    var incr = findClosestFromEventTarget(ev, '.qty-incr');
    if(incr){
      var row = (incr.closest && incr.closest('.cart-row')) || document.querySelector('.cart-row[data-id="' + (incr.getAttribute('data-id')||'') + '"]');
      if(!row) return;
      var inp = row.querySelector && row.querySelector('.qty-input');
      if(!inp) return;
      var nv = Math.max(1, (parseInt(inp.value, 10)||1) + 1);
      inp.value = nv;
      
      var id = row.getAttribute('data-id') || incr.getAttribute('data-id');
      // optimistic UI update
      try{ var sub = row.querySelector('.item-subtotal'); if(sub){ var price = parseFloat(sub.getAttribute('data-price'))||0; sub.textContent = formatRp(price * nv); } }catch(e){}
      try{ recalcCartPageTotal(); }catch(e){}
      // persist change
      ajax({ _csrf: window.CSRF_TOKEN, action: 'update', id: id, qty: nv }, function(err,res){ if(!err && res && res.success){ try{ if(!document.getElementById('cartList')){ try{ updateTotals(res.cart); }catch(e){} } }catch(e){} try{ if(res && typeof res.cart_count !== 'undefined'){ var el = document.getElementById('cartCount'); if(el) el.textContent = res.cart_count; } }catch(e){} } });
      return;
    }

    var rem = findClosestFromEventTarget(ev, '.remove-item');
    if(rem){
      var id = rem.getAttribute('data-id');
      var row = document.querySelector('.cart-row[data-id="'+id+'"]');
      var name = '';
      try{ var nm = row && row.querySelector('.cart-item-name'); if(nm) name = nm.textContent.trim(); }catch(e){}
      try{ removeItem(id, name); }catch(e){}
      return;
    }
  });

  // single change handler for qty inputs
  document.addEventListener('change', function(ev){
    var inp = findClosestFromEventTarget(ev, '.qty-input');
    if(!inp) return;
    var id = inp.getAttribute('data-id');
    var nv = Math.max(1, parseInt(inp.value, 10)||1); inp.value = nv;
    // optimistic update of subtotal + total
    try{ var rowImmediate = document.querySelector('.cart-row[data-id="'+id+'"]'); if(rowImmediate){ var subImmediate = rowImmediate.querySelector('.item-subtotal'); if(subImmediate){ var priceImmediate = parseFloat(subImmediate.getAttribute('data-price'))||0; subImmediate.textContent = formatRp(priceImmediate * nv); } } }catch(e){}
    try{ recalcCartPageTotal(); }catch(e){}
    ajax({ _csrf: window.CSRF_TOKEN, action: 'update', id: id, qty: nv }, function(err,res){ if(!err && res && res.success){ try{ if(!document.getElementById('cartList')){ try{ updateTotals(res.cart); }catch(e){} } }catch(e){} try{ if(res && typeof res.cart_count !== 'undefined'){ var el = document.getElementById('cartCount'); if(el) el.textContent = res.cart_count; } }catch(e){} } });
  });

  // Sync when other tabs/windows update cart (localStorage change) or when a custom event is dispatched
  window.addEventListener('storage', function(e){ try{ var key = window.getCartKey ? window.getCartKey() : 'pi_cart'; if(e.key === key){ // try to rebuild DOM from new value instead of full reload
        try{ var payload = null; try{ payload = e.newValue ? JSON.parse(e.newValue) : null; }catch(pe){ try{ payload = localStorage.getItem(key) ? JSON.parse(localStorage.getItem(key)) : null; }catch(_){} }
          if(payload){ rebuildCartFrom(payload); }else{ /* fallback: reload */ try{ location.reload(); }catch(_){} }
        }catch(e){} } }catch(err){} });
  window.addEventListener('pi_cart_updated', function(e){ try{ // try to rebuild DOM from event detail.cart if provided
      try{ var payload = (e && e.detail && e.detail.cart) ? e.detail.cart : null; if(!payload && window.getCartKey){ try{ payload = localStorage.getItem(window.getCartKey()) ? JSON.parse(localStorage.getItem(window.getCartKey())) : null; }catch(_){} }
          if(payload){ rebuildCartFrom(payload); }else{ try{ location.reload(); }catch(_){} }
      }catch(err){} }catch(err){} });

    // Helper to recalc total on cart page based on checked rows and qty inputs
    function recalcCartPageTotal(){ try{ var total = 0; document.querySelectorAll('.cart-row').forEach(function(r){ try{ var cb = r.querySelector('.order-item-checkbox'); if(cb && !cb.checked) return; var sub = r.querySelector('.item-subtotal'); var price = sub ? (parseFloat(sub.getAttribute('data-price'))||0) : 0; var qtyEl = r.querySelector('.qty-input'); var qty = qtyEl ? Math.max(1, parseInt(qtyEl.value)||1) : 1; total += price * qty; }catch(e){} }); var el = document.getElementById('cartTotalVal'); if(el) el.textContent = new Intl.NumberFormat('id-ID').format(total); }catch(e){ console.error('recalcCartPageTotal error', e); } }

    // On page load, reset checkboxes to unchecked, reset total to 0 and attach qty handlers
    try{
      function onReadyAttach(){
        try{ if(typeof attachQtyButtons === 'function') attachQtyButtons(); }catch(e){}
        try{ recalcCartPageTotal(); }catch(e){}
      }
      if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onReadyAttach); else onReadyAttach();
    }catch(e){}

    // Fallback: attach direct click handlers to existing +/- buttons to ensure clicks always work.
    function attachDirectQtyHandlers(){
      try{
        function handleIncrClick(ev){
          try{ ev.stopPropagation(); ev.preventDefault(); }catch(e){}
          var btn = ev.currentTarget || ev.target;
          var id = btn.getAttribute('data-id');
          var row = btn.closest && btn.closest('.cart-row') || document.querySelector('.cart-row[data-id="' + (id||'') + '"]');
          if(!row) return;
          var inp = row.querySelector('.qty-input'); if(!inp) return;
          var nv = Math.max(1, (parseInt(inp.value,10)||1) + 1); inp.value = nv;
          try{ var sub = row.querySelector('.item-subtotal'); if(sub){ var price = parseFloat(sub.getAttribute('data-price'))||0; sub.textContent = formatRp(price * nv); } }catch(e){}
          try{ recalcCartPageTotal(); }catch(e){}
          try{ ajax({ _csrf: window.CSRF_TOKEN, action: 'update', id: id, qty: nv }, function(){ /* ignore result here */ }); }catch(e){}
        }
        function handleDecrClick(ev){
          try{ ev.stopPropagation(); ev.preventDefault(); }catch(e){}
          var btn = ev.currentTarget || ev.target;
          var id = btn.getAttribute('data-id');
          var row = btn.closest && btn.closest('.cart-row') || document.querySelector('.cart-row[data-id="' + (id||'') + '"]');
          if(!row) return;
          var inp = row.querySelector('.qty-input'); if(!inp) return;
          var nv = Math.max(1, (parseInt(inp.value,10)||1) - 1); inp.value = nv;
          try{ var sub = row.querySelector('.item-subtotal'); if(sub){ var price = parseFloat(sub.getAttribute('data-price'))||0; sub.textContent = formatRp(price * nv); } }catch(e){}
          try{ recalcCartPageTotal(); }catch(e){}
          try{ ajax({ _csrf: window.CSRF_TOKEN, action: 'update', id: id, qty: nv }, function(){ }); }catch(e){}
        }
        // attach once (for existing buttons); if rows are rebuilt later, call this again to bind new buttons
        document.querySelectorAll('.qty-incr').forEach(function(b){ try{ if(b.getAttribute('data-direct-bound')) return; b.addEventListener('click', handleIncrClick); b.setAttribute('data-direct-bound','1'); }catch(e){} });
        document.querySelectorAll('.qty-decr').forEach(function(b){ try{ if(b.getAttribute('data-direct-bound')) return; b.addEventListener('click', handleDecrClick); b.setAttribute('data-direct-bound','1'); }catch(e){} });
      }catch(e){ console.error('attachDirectQtyHandlers error', e); }
    }
    // attach now for existing elements
    try{ attachDirectQtyHandlers(); }catch(e){}

    // Also attach direct handlers for remove buttons so trash icon always works
    function attachDirectRemoveHandlers(){
      try{
        function onRemoveClick(ev){
          try{ ev.stopPropagation(); ev.preventDefault(); }catch(e){}
          var btn = ev.currentTarget || ev.target;
          var id = btn.getAttribute('data-id');
          var row = btn.closest && btn.closest('.cart-row') || document.querySelector('.cart-row[data-id="' + (id||'') + '"]');
          var name = '';
          try{ var nm = row && row.querySelector('.cart-item-name'); if(nm) name = nm.textContent.trim(); }catch(e){}
          try{ removeItem(id, name); }catch(e){}
        }
        document.querySelectorAll('.remove-item').forEach(function(b){ try{ if(b.getAttribute('data-direct-bound')) return; b.addEventListener('click', onRemoveClick); b.setAttribute('data-direct-bound','1'); }catch(e){} });
      }catch(e){ console.error('attachDirectRemoveHandlers error', e); }
    }
    try{ attachDirectRemoveHandlers(); }catch(e){}

    // Update total when an order-item-checkbox or qty changes on this page
    document.addEventListener('change', function(ev){ try{ var cb = findClosestFromEventTarget(ev, '.order-item-checkbox'); if(cb){ try{ // persist checked state to localStorage so rebuilds keep the checkbox visible/state
          var id = cb.getAttribute('data-id'); var key = (window.getCartKey ? window.getCartKey() : 'pi_cart'); try{ var cart = localStorage.getItem(key) ? JSON.parse(localStorage.getItem(key)) : {}; if(cart && cart[id]){ cart[id].checked = !!cb.checked; localStorage.setItem(key, JSON.stringify(cart)); try{ window.dispatchEvent(new CustomEvent('pi_cart_updated', { detail: { cart: cart } })); }catch(e){} } }catch(e){}
        }catch(e){}
        recalcCartPageTotal(); return; } var qty = findClosestFromEventTarget(ev, '.qty-input'); if(qty){ setTimeout(recalcCartPageTotal, 50); return; } }catch(e){} });

    // Prepare checkout form: include only checked item ids when submitting
    var checkoutForm = document.getElementById('cartCheckoutForm');
    if(checkoutForm){
      checkoutForm.addEventListener('submit', function(e){
        var ids = [];
        document.querySelectorAll('.cart-row').forEach(function(r){ try{ var cb = r.querySelector('.order-item-checkbox'); if(cb && !cb.checked) return; ids.push(r.getAttribute('data-id')); }catch(_){} });
        if(!ids.length){ e.preventDefault(); alert('Keranjang kosong.'); return; }
           try{
             // remove any previously appended place_ids[] or qty[...] hidden inputs safely
             var allInputs = Array.prototype.slice.call(checkoutForm.querySelectorAll('input'));
             allInputs.forEach(function(x){ try{ if(x.name === 'place_ids[]' || (x.name && x.name.indexOf('qty[') === 0)){ x.parentNode.removeChild(x); } }catch(e){} });
             ids.forEach(function(id){
               var h = document.createElement('input'); h.type='hidden'; h.name='place_ids[]'; h.value = id; checkoutForm.appendChild(h);
               // also include qty for this id
               try{ var qel = document.querySelector('.cart-row[data-id="' + id + '"] .qty-input'); var qv = qel ? Math.max(1, parseInt(qel.value)||1) : 1; var qh = document.createElement('input'); qh.type='hidden'; qh.name = 'qty[' + id + ']'; qh.value = qv; checkoutForm.appendChild(qh); }catch(e){}
             });
           }catch(_){ }
      });
    }

})();
</script>

<!-- Confirm Delete Modal -->
<div id="confirmDeleteModal" role="dialog" aria-modal="true" style="display:none;position:fixed;inset:0;align-items:center;justify-content:center;background:rgba(0,0,0,0.45);z-index:2147483700">
  <div style="width:92%;max-width:480px;background:#fff;border-radius:10px;padding:16px;box-shadow:0 18px 64px rgba(2,6,23,0.3);">
    <div id="confirmDeleteMessage" style="margin-bottom:12px;color:#111;font-weight:700"></div>
    <div style="display:flex;gap:8px;justify-content:flex-end">
      <button id="confirmDeleteNo" type="button" style="padding:8px 12px;border-radius:8px;border:1px solid #d1d5db;background:#fff;color:#000;font-weight:700;cursor:pointer">Batal</button>
      <button id="confirmDeleteYes" type="button" style="padding:8px 12px;border-radius:8px;border:none;background:#ef4444;color:#fff;cursor:pointer">Iya</button>
    </div>
  </div>
</div>

</body>
</html>