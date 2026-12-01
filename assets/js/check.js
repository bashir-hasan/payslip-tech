(function () {
  var f = document.getElementById('file'), hint = document.getElementById('check-hint'), form = document.getElementById('check-form');
  if (!f || !('BarcodeDetector' in window)) return;
  f.addEventListener('change', function () {
    var file = f.files[0];
    if (!file || file.type.indexOf('image/') !== 0) return;
    createImageBitmap(file).then(function (bmp) {
      return new BarcodeDetector({ formats: ['qr_code'] }).detect(bmp);
    }).then(function (codes) {
      if (!codes.length) { hint.textContent = 'No QR code found in that photo. Type the code printed under it instead.'; return; }
      document.getElementById('text').value = codes[0].rawValue;
      f.value = '';
      form.submit();
    }).catch(function () { hint.textContent = 'Could not read that photo. Type the code printed under the QR code instead.'; });
  });
})();
