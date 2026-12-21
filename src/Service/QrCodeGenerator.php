<?php

namespace App\Service;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;

/** Draws a QR code as inline SVG, in the ink color of the boarding pass. */
final class QrCodeGenerator
{
    public function svg(string $data): string
    {
        return (new Builder(
            writer: new SvgWriter(),
            writerOptions: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true],
            data: $data,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 200,
            margin: 0,
            foregroundColor: new Color(21, 33, 43),
            backgroundColor: new Color(255, 255, 255),
        ))->build()->getString();
    }
}
