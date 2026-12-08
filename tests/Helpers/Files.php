<?php

use Illuminate\Http\UploadedFile;

const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

/**
 * Un PDF de verdad (no `fake()`): el MIME sale del contenido, como en producción.
 */
function realPdf(string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'cr-pdf-');
    file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

    return new UploadedFile($path, $name, 'application/pdf', null, true);
}
