<?php
require_once '../fpdf/fpdf.php';
require_once '../fpdi/src/autoload.php';
require_once '../logger.php';

use setasign\Fpdi\Fpdi;

// Log PDF stamping function access
app_log_event('stamp_pdf', 'function_accessed', [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
]);

// ✅ Extend FPDI to allow rotation
class PDF_Rotate extends FPDI {
    protected $angle = 0;

    function Rotate($angle, $x = -1, $y = -1) {
        if ($x == -1) $x = $this->x;
        if ($y == -1) $y = $this->y;
        if ($this->angle != 0)
            $this->_out('Q');
        $this->angle = $angle;
        if ($angle != 0) {
            $angle *= M_PI / 180;
            $c = cos($angle);
            $s = sin($angle);
            $cx = $x * $this->k;
            $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf(
                'q %.3F %.3F %.3F %.3F %.3F %.3F cm 1 0 0 1 %.3F %.3F cm',
                $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy
            ));
        }
    }

    function _endpage() {
        if ($this->angle != 0) {
            $this->angle = 0;
            $this->_out('Q');
        }
        parent::_endpage();
    }
}

// ✅ Main stamping function
function stampPDF($inputPath, $outputPath) {
    app_log_event('stamp_pdf', 'stamping_started', [
        'input_path' => $inputPath,
        'output_path' => $outputPath,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);

    try {
        $pdf = new PDF_Rotate();
        $pageCount = $pdf->setSourceFile($inputPath);

        for ($i = 1; $i <= $pageCount; $i++) {
            $tplId = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tplId);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tplId);

            // ✅ Watermark
            $pdf->SetFont('Arial', 'B', 30);
            $pdf->SetTextColor(220, 0, 0);
            $pdf->Rotate(45, 60, 60);
            $pdf->Text(30, 120, 'APPROVED - SONY SUGAR HR');
            $pdf->Rotate(0); // Reset rotation

            // ✅ HR Logo (perfectly centered on page)
            $hrLogoPath = __DIR__ . "/human_resource.png";
            $logoWidth = 50;
            $logoHeight = 25;

            if (file_exists($hrLogoPath)) {
                $x = ($size['width'] - $logoWidth) / 2;     // Center horizontally
                $y = ($size['height'] - $logoHeight) / 2;    // Center vertically
                $pdf->Image($hrLogoPath, $x, $y, $logoWidth);
            }

            // ✅ Signature (bottom-right above date)
            $signaturePath = __DIR__ . "/signature.png";
            $signatureWidth = 40;
            $signatureHeight = 20;
            $marginRight = 15;
            $marginBottom = 30;

            if (file_exists($signaturePath)) {
                $xPos = $size['width'] - $signatureWidth - $marginRight;
                $yPos = $size['height'] - $marginBottom - $signatureHeight;
                $pdf->Image($signaturePath, $xPos, $yPos, $signatureWidth);
            }

            // ✅ Approval Date (bottom-right, below signature)
            $pdf->SetFont('Arial', 'I', 11);
            $pdf->SetTextColor(0, 150, 0); // professional green
            $pdf->SetXY($xPos, $yPos + $signatureHeight + 2);
            $pdf->Cell($signatureWidth + 10, 6, 'Approved on: ' . date("F j, Y"), 0, 1, 'R');
        }

        $pdf->Output('F', $outputPath);
        app_log_event('stamp_pdf', 'stamping_completed', [
            'input_path' => $inputPath,
            'output_path' => $outputPath,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
        return true;

    } catch (Exception $e) {
        error_log("PDF Stamping Error: " . $e->getMessage());
        app_log_event('stamp_pdf', 'stamping_failed', [
            'input_path' => $inputPath,
            'output_path' => $outputPath,
            'error' => $e->getMessage(),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
        return false;
    }
}
?>
