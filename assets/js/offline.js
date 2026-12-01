(function () {
  var out = document.getElementById('bundle-out'), go = document.getElementById('bundle-go');
  if (!go) return;
  function canon(v) {
    if (Array.isArray(v)) return '[' + v.map(canon).join(',') + ']';
    if (v && typeof v === 'object') return '{' + Object.keys(v).sort().map(function (k) { return JSON.stringify(k) + ':' + canon(v[k]); }).join(',') + '}';
    return JSON.stringify(v);
  }
  function b64u(s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '='; var b = atob(s), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return a; }
  function say(ok, msg) { out.textContent = msg; out.style.color = ok ? '#0b7a70' : '#b91c1c'; out.style.fontWeight = '600'; }
  function check(text) {
    var bundle;
    try { bundle = JSON.parse(text); } catch (e) { return say(false, 'This is not valid JSON.'); }
    if (!bundle || !bundle.payload || !bundle.signature || bundle.alg !== 'Ed25519') return say(false, 'This does not look like a PaySlip.tech bundle.');
    if (!window.crypto || !crypto.subtle) return say(false, 'Your browser cannot run this check. Use the command line tool from the project repository.');
    fetch('/.well-known/payslip-keys.json').then(function (r) { return r.json(); }).then(function (k) {
      var key = (k.keys || []).filter(function (x) { return x.kid === bundle.kid; })[0];
      if (!key) return say(false, 'Unknown signing key (' + bundle.kid + ').');
      return crypto.subtle.importKey('raw', b64u(key.public_key), { name: 'Ed25519' }, false, ['verify']).then(function (pk) {
        return crypto.subtle.verify({ name: 'Ed25519' }, pk, b64u(bundle.signature), new TextEncoder().encode(canon(bundle.payload)));
      }).then(function (ok) {
        var p = bundle.payload;
        say(ok, ok ? 'Signature is VALID. ' + (p.employer || '') + ' issued ' + p.code + (p.period ? ' for ' + p.period : '') + '. Check ' + (p.issuer || '') + 'v/' + p.code + ' to confirm it was not revoked.' : 'Signature is NOT valid. Do not trust this file.');
      });
    }).catch(function () { say(false, 'Could not run the check. Your browser may not support Ed25519 yet, or the key could not be loaded.'); });
  }
  go.addEventListener('click', function () {
    var f = document.getElementById('bundle').files[0], t = document.getElementById('bundle-text').value.trim();
    if (f) { var r = new FileReader(); r.onload = function () { check(String(r.result)); }; r.readAsText(f); } else if (t) check(t); else say(false, 'Choose a file or paste the JSON.');
  });
})();
