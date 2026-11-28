import QRCode from 'qrcode';
const canvas=document.getElementById('totp-qr');
const status=document.getElementById('qr-status');
if(canvas && status){
 const uri=canvas.dataset.uri;
 delete canvas.dataset.uri;
 QRCode.toCanvas(canvas,uri,{width:256,margin:4,errorCorrectionLevel:'M'}).then(()=>{status.textContent='Inquadra il QR Code con Authenticator.';}).catch(()=>{canvas.hidden=true;status.textContent='QR non disponibile: usa la chiave manuale.';});
}
document.getElementById('copy-secret')?.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(document.getElementById('totp-secret').textContent.trim());status.textContent='Chiave copiata. Cancella gli appunti dopo la configurazione.';}catch{status.textContent='Seleziona e copia manualmente la chiave.';}});
