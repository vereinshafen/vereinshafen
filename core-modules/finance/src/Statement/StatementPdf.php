<?php

namespace Vereinshafen\Finance\Statement;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Finance\Account\BalanceService;

/** Renders the statement as a PDF with Dompdf. */
final readonly class StatementPdf
{
    private const string FONT = 'DejaVu Sans';
    /** A table of more than about a hundred rows costs Dompdf too much memory, so the transfers come in blocks. */
    private const int TABLE_ROWS = 100;

    public function __construct(
        private Environment $twig,
        private Settings $settings,
        private string $directory,
    ) {
    }

    /** @param list<string> $areaNames */
    public function render(Statement $statement, array $areaNames): string
    {
        (new Filesystem())->mkdir($this->directory);
        $options = new Options();
        $options->set('defaultFont', self::FONT);
        $options->set('fontDir', $this->directory);
        $options->set('fontCache', $this->directory);
        $options->set('tempDir', $this->directory);
        $options->set('isJavascriptEnabled', false);

        $html = $this->twig->render('@Finance/statement/pdf.html.twig', [
            'club' => (string) $this->settings->get('club.name'),
            'statement' => $statement,
            'areas' => $areaNames,
            'created' => BalanceService::today(),
            'transfer_blocks' => array_chunk($statement->transfers, self::TABLE_ROWS),
        ]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();
        $dompdf->getCanvas()->page_script(static function (int $number, int $count, Canvas $canvas, FontMetrics $metrics): void {
            $text = sprintf('Seite %d von %d', $number, $count);
            $font = $metrics->getFont(self::FONT) ?? self::FONT;
            $size = 8;
            $canvas->text(($canvas->get_width() - $metrics->getTextWidth($text, $font, $size)) / 2, $canvas->get_height() - 28, $text, $font, $size);
        });

        return (string) $dompdf->output();
    }
}
