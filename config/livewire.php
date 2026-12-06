<?php

/*
| Csak az eltérés a Livewire alapbeállításaitól (a többi a csomag configjából jön).
*/

return [

    // A Livewire ne injektálja a JS/CSS-t minden HTML-válaszba: a látogatói oldalon
    // nincs JavaScript. A Filament panelen az App\Http\Middleware\InjectLivewireAssets
    // kapcsolja be (a Filament magától nem tölti be a Livewire szkriptjét).
    'inject_assets' => false,

];
