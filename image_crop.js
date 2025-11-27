document.addEventListener('DOMContentLoaded', function(){
  function createModal(){
    var modal = document.createElement('div');
    modal.style = 'position:fixed;inset:0;background:rgba(0,0,0,0.6);display:flex;align-items:center;justify-content:center;z-index:10000';
    var box = document.createElement('div'); box.style = 'background:#fff;padding:12px;border-radius:8px;max-width:90%;max-height:90%;overflow:auto';
    var canvas = document.createElement('canvas'); canvas.style.maxWidth='100%'; canvas.style.height='auto';
    var info = document.createElement('div'); info.style.margin='8px 0';
    var btnCrop = document.createElement('button'); btnCrop.textContent='Crop & Use'; btnCrop.style.marginRight='8px';
    var btnClose = document.createElement('button'); btnClose.textContent='Cancel';
    box.appendChild(canvas); box.appendChild(info); box.appendChild(btnCrop); box.appendChild(btnClose);
    modal.appendChild(box);
    document.body.appendChild(modal);
    return {modal:modal, canvas:canvas, info:info, btnCrop:btnCrop, btnClose:btnClose};
  }

  function dataURLToFile(dataurl, filename){
    var arr = dataurl.split(','), mime = arr[0].match(/:(.*?);/)[1], bstr = atob(arr[1]), n = bstr.length, u8arr = new Uint8Array(n);
    while(n--){ u8arr[n] = bstr.charCodeAt(n); }
    return new File([u8arr], filename, {type:mime});
  }

  // Expose a function to open cropper for a specific input and file index
  window.openCropper = function(input, idx){
    try{
      if(!input || !input.files || !input.files[idx]){ alert('Foto tidak ditemukan.'); return; }
      var file = input.files[idx];
      var reader = new FileReader();
      reader.onload = function(ev){
        var mod = createModal();
        var canvas = mod.canvas; var ctx = canvas.getContext('2d');
        var image = new Image(); image.onload = function(){
          // fit canvas to image (max 1200px)
          var max = 1200; var w = image.width, h = image.height, scale = Math.min(1, max / Math.max(w,h));
          canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
          ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
          mod.info.textContent = 'Drag untuk memilih area crop, lepaskan untuk menyelesaikan.';
          var startX=0,startY=0,endX=0,endY=0, dragging=false;
          function drawOverlay(){
            ctx.clearRect(0,0,canvas.width,canvas.height);
            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
            if(dragging || (endX>startX && endY>startY)){
              var x=Math.min(startX,endX), y=Math.min(startY,endY), w=Math.abs(endX-startX), h=Math.abs(endY-startY);
              ctx.strokeStyle='rgba(255,255,255,0.9)'; ctx.lineWidth=2; ctx.strokeRect(x,y,w,h);
              ctx.fillStyle='rgba(0,0,0,0.3)'; ctx.fillRect(x,y,w,h);
            }
          }
          canvas.onmousedown = function(ev2){ var r=canvas.getBoundingClientRect(); startX = ev2.clientX - r.left; startY = ev2.clientY - r.top; endX=startX; endY=startY; dragging=true; }
          canvas.onmousemove = function(ev2){ if(!dragging) return; var r=canvas.getBoundingClientRect(); endX = ev2.clientX - r.left; endY = ev2.clientY - r.top; drawOverlay(); }
          canvas.onmouseup = function(ev2){ dragging=false; drawOverlay(); }
          mod.btnCrop.onclick = function(){
            var x=Math.min(startX,endX), y=Math.min(startY,endY), w=Math.abs(endX-startX), h=Math.abs(endY-startY);
            if(w < 10 || h < 10){ alert('Pilih area crop yang valid.'); return; }
            var tmp = document.createElement('canvas'); tmp.width = w; tmp.height = h; var tctx = tmp.getContext('2d');
            var scaleX = image.width / canvas.width, scaleY = image.height / canvas.height;
            tctx.drawImage(image, x*scaleX, y*scaleY, w*scaleX, h*scaleY, 0,0,w,h);
            var dataurl = tmp.toDataURL('image/jpeg', 0.85);
            var newFile = dataURLToFile(dataurl, (file.name.replace(/\.[^\.]+$/, '') + '.jpg'));
            // replace file in input.files at index idx
            try{
              var dt = new DataTransfer();
              Array.from(input.files).forEach(function(f2, j){ if(j===idx) dt.items.add(newFile); else dt.items.add(f2); });
              input.files = dt.files;
              // dispatch change so previews update
              input.dispatchEvent(new Event('change', { bubbles: true }));
            }catch(e){ console.warn('replace file error', e); }
            // close modal
            document.body.removeChild(mod.modal);
          };
          mod.btnClose.onclick = function(){ document.body.removeChild(mod.modal); };
        };
        image.src = ev.target.result;
      };
      reader.readAsDataURL(file);
    }catch(e){ console.error('openCropper', e); alert('Terjadi kesalahan saat membuka cropper.'); }
  };

  // Open cropper for an existing server image: fetch by filename, crop, then insert resulting File into input at index
  window.openCropperExisting = function(input, existingId, filename, insertIndex){
    try{
      if(!filename) return alert('Nama file tidak tersedia.');
      // fetch image as blob
      fetch('serve_image.php?file=' + encodeURIComponent(filename)).then(function(res){ return res.blob(); }).then(function(blob){
        var fileName = filename.split('/').pop();
        var file = new File([blob], fileName, { type: blob.type || 'image/jpeg' });
        var reader = new FileReader();
        reader.onload = function(ev){
          var mod = createModal();
          var canvas = mod.canvas; var ctx = canvas.getContext('2d');
          var image = new Image(); image.onload = function(){
            var max = 1200; var w = image.width, h = image.height, scale = Math.min(1, max / Math.max(w,h));
            canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
            mod.info.textContent = 'Drag untuk memilih area crop, lepaskan untuk menyelesaikan.';
            var startX=0,startY=0,endX=0,endY=0, dragging=false;
            function drawOverlay(){ ctx.clearRect(0,0,canvas.width,canvas.height); ctx.drawImage(image, 0, 0, canvas.width, canvas.height); if(dragging || (endX>startX && endY>startY)){ var x=Math.min(startX,endX), y=Math.min(startY,endY), w=Math.abs(endX-startX), h=Math.abs(endY-startY); ctx.strokeStyle='rgba(255,255,255,0.9)'; ctx.lineWidth=2; ctx.strokeRect(x,y,w,h); ctx.fillStyle='rgba(0,0,0,0.3)'; ctx.fillRect(x,y,w,h); } }
            canvas.onmousedown = function(ev2){ var r=canvas.getBoundingClientRect(); startX = ev2.clientX - r.left; startY = ev2.clientY - r.top; endX=startX; endY=startY; dragging=true; }
            canvas.onmousemove = function(ev2){ if(!dragging) return; var r=canvas.getBoundingClientRect(); endX = ev2.clientX - r.left; endY = ev2.clientY - r.top; drawOverlay(); }
            canvas.onmouseup = function(ev2){ dragging=false; drawOverlay(); }
            mod.btnCrop.onclick = function(){
              var x=Math.min(startX,endX), y=Math.min(startY,endY), w=Math.abs(endX-startX), h=Math.abs(endY-startY);
              if(w < 10 || h < 10){ alert('Pilih area crop yang valid.'); return; }
              var tmp = document.createElement('canvas'); tmp.width = w; tmp.height = h; var tctx = tmp.getContext('2d');
              var scaleX = image.width / canvas.width, scaleY = image.height / canvas.height;
              tctx.drawImage(image, x*scaleX, y*scaleY, w*scaleX, h*scaleY, 0,0,w,h);
              var dataurl = tmp.toDataURL('image/jpeg', 0.85);
              var newFile = dataURLToFile(dataurl, (file.name.replace(/\.[^\.]+$/, '') + '.jpg'));
              try{
                // if existingId present, mark it for removal so server deletes old image when saving
                if(existingId && window.markExistingRemoved) try{ window.markExistingRemoved(existingId); }catch(e){}
                // insert new file at insertIndex in the input.files
                if(typeof insertFileAtIndex === 'function'){
                  insertFileAtIndex(input, newFile, insertIndex);
                } else {
                  // fallback: append
                  var dt = new DataTransfer(); Array.from(input.files || []).forEach(function(f){ dt.items.add(f); }); dt.items.add(newFile); input.files = dt.files; input.dispatchEvent(new Event('change', { bubbles: true }));
                }
              }catch(e){ console.warn('replace existing file error', e); }
              document.body.removeChild(mod.modal);
            };
            mod.btnClose.onclick = function(){ document.body.removeChild(mod.modal); };
          };
          image.src = ev.target.result;
        };
        reader.readAsDataURL(file);
      }).catch(function(err){ console.error('fetch image for crop failed', err); alert('Gagal mengambil gambar untuk crop.'); });
    }catch(e){ console.error('openCropperExisting', e); alert('Terjadi kesalahan saat membuka cropper existing.'); }
  };

});
