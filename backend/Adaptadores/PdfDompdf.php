<?php

namespace Patronato\Backend\Adaptadores;

use Barryvdh\DomPDF\Facade\Pdf;
use Patronato\Backend\Contratos\GeneradorPdf;

// Patrón Adapter (estructural): adapta la librería dompdf a la interfaz GeneradorPdf del sistema
/**
 * Genera los PDF con dompdf, que funciona solo con PHP
 */
class PdfDompdf implements GeneradorPdf
{
    public function generar(string $vista, array $datos): string
    {
        return Pdf::loadView($vista, $datos)->setPaper('letter')->output();
    }
}
