<?php
// Plugin di prova: usa una capacità non dichiarata (db) → deve essere fermato.
return static function (TwcPluginApi $tps): void { $tps->table('x'); };
