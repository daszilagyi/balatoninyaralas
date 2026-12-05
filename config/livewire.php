<?php

/*
| Csak az eltérés a Livewire alapbeállításaitól (a többi a csomag configjából jön).
*/

return [

    // A Livewire ne injektálja a JS/CSS-t minden HTML-válaszba: a látogatói oldalon
    // nincs JavaScript. A Filament admin a saját elrendezésében tölti be
    // (@filamentScripts(withCore: true)).
    'inject_assets' => false,

];
