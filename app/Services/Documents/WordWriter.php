<?php

namespace App\Services\Documents;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Écrit un document PhpWord au format .docx et le renvoie en téléchargement.
 */
final class WordWriter
{
    public function fichier(PhpWord $word): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'cw-docx-');
        if ($chemin === false) {
            throw new \RuntimeException('Impossible de créer un fichier temporaire.');
        }
        IOFactory::createWriter($word, 'Word2007')->save($chemin);

        return $chemin;
    }

    public function telecharger(PhpWord $word, string $fichier): BinaryFileResponse
    {
        return response()
            ->download($this->fichier($word), $fichier.'.docx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Cache-Control' => 'private, no-store',
            ])
            ->deleteFileAfterSend();
    }
}
