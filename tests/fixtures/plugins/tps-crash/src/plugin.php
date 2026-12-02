<?php
// Plugin di prova: errore fatale non intercettabile (memoria) per verificare la quarantena a fine richiesta.
return static function (TwcPluginApi $tps): void {
    if (getenv('TPS_CRASH_FATAL') === '1') { $a = []; while (true) $a[] = str_repeat('x', 1 << 20); }
    throw new LogicException('guasto simulato');
};
