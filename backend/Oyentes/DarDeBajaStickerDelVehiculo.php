<?php

namespace Patronato\Backend\Oyentes;

use Patronato\Backend\Eventos\VehiculoDadoDeBaja;
use Patronato\Backend\Services\StickerService;

/**
 * Un vehículo dado de baja no conserva su sticker
 */
class DarDeBajaStickerDelVehiculo
{
    public function __construct(private StickerService $stickers) {}

    public function handle(VehiculoDadoDeBaja $evento): void
    {
        $this->stickers->darDeBajaDeVehiculo($evento->usuario, $evento->vehiculo, $evento->motivo);
    }
}
