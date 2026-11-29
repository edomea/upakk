#!/bin/sh
# Compila il generatore QR TOTP locale (nessun servizio esterno) in backend/totp-qr-v1.js
# e verifica con un QR sintetico che la libreria produca un codice decodificabile.
# Uso: sh scripts/build-totp-qr.sh <file-di-output>
set -eu
OUT=$(realpath -m "${1:-backend/totp-qr-v1.js}")
SRC=$(realpath "$(dirname "$0")/../backend/totp-qr-entry.mjs")
WORK=$(mktemp -d)
cp "$SRC" "$WORK/"
cd "$WORK"
npm init -y >/dev/null
npm install --ignore-scripts --no-audit --no-fund --save-exact qrcode@1.5.4 esbuild@0.25.12 jsqr@1.4.0 pngjs@7.0.0 >/dev/null
node - <<'NODE'
const QR = require('qrcode'); const {PNG} = require('pngjs'); const decode = require('jsqr'); const assert = require('node:assert/strict');
const uri = 'otpauth://totp/Test:Admin?secret=JBSWY3DPEHPK3PXP&issuer=Test&algorithm=SHA1&digits=6&period=30';
QR.toBuffer(uri,{width:256,margin:4,errorCorrectionLevel:'M'}).then(buf=>{const p=PNG.sync.read(buf);assert.equal(decode(new Uint8ClampedArray(p.data),p.width,p.height).data,uri);console.log('QR sintetico decodificato correttamente');}).catch(e=>{console.error(e);process.exit(1);});
NODE
node node_modules/esbuild/bin/esbuild totp-qr-entry.mjs --bundle --platform=browser --minify --log-level=warning --outfile="$OUT"
test -s "$OUT"
rm -rf "$WORK"
echo "Bundle QR: $OUT"
