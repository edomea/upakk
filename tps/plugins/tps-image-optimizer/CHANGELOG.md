# Changelog — TPS Image Optimizer

## 0.1.0 — 06/12/2026
- **Varianti WebP**, e AVIF se il server lo sa scrivere, a 480/800/1200/1600 px:
  - per le foto dell'editor (`/media/`) e dell'e-commerce (`<privato>/catalog/media/`);
  - contratto `images.variants` del Core;
  - originali mai toccati, scrittura atomica.
- **Quando lavora**:
  - subito dopo il caricamento (servizio `images.optimize`);
  - ogni ora a lotti;
  - varianti orfane cancellate.
- **Foto della build**: solo controllo, con peso e misure.
- **Regole Google sulle pagine pubblicate**, controllate ogni notte.
- **Pannello tecnico "Foto"** a riquadri: server, totali e risparmio, 20 foto più pesanti, regole Google, impostazioni, registro.
