<?php
// ============================================================
// Campus Copilot — includes/doc_export.php
// Pure-PHP PDF (1.4) and DOCX (OOXML) generator with a
// professional Minhaj University Lahore cover page.
// Zero external binaries required — works on Vercel & XAMPP.
// ============================================================

function pdf_escape_text($s)
{
    $s = preg_replace('/[^\x20-\x7E]/', ' ', (string) $s);
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
}

/**
 * Generates a valid multi-page PDF binary string with cover page + body.
 */
function generate_assignment_pdf(array $meta, $bodyText)
{
    $pages = [];

    // Page 1: Professional Cover Page
    $c = "BT\n";
    $c .= "/F2 18 Tf 72 740 Td (MINHAJ UNIVERSITY LAHORE) Tj\n";
    $c .= "/F1 11 Tf 0 -22 Td (Faculty of Computer Science & Information Technology) Tj\n";
    $c .= "0 -14 Td ([ University Logo Placeholder ]) Tj\n";
    $c .= "ET\n0.15 0.39 0.92 RG 2 w 72 685 m 540 685 l S\nBT\n";
    $c .= "/F2 16 Tf 72 620 Td (" . pdf_escape_text(substr($meta['topic'] ?? 'Assignment Submission', 0, 70)) . ") Tj\n";
    $c .= "/F1 12 Tf 0 -48 Td (Course / Subject: " . pdf_escape_text($meta['subject'] ?? 'N/A') . ") Tj\n";
    $c .= "0 -24 Td (Instructor: " . pdf_escape_text($meta['teacher'] ?? 'TBA') . ") Tj\n";
    $c .= "0 -36 Td (Submitted By: " . pdf_escape_text($meta['student_name'] ?? '') . ") Tj\n";
    $c .= "0 -24 Td (Roll Number: " . pdf_escape_text($meta['roll_no'] ?? '') . ") Tj\n";
    $c .= "0 -24 Td (Program / Section: " . pdf_escape_text($meta['section'] ?? 'BSCS') . ") Tj\n";
    $c .= "0 -24 Td (Date: " . pdf_escape_text(date('F j, Y')) . ") Tj\n";
    $c .= "/F1 9 Tf 0 -220 Td (Prepared with Campus Copilot — Review and upload manually on cms.mul.edu.pk) Tj\n";
    $c .= "ET\n";
    $pages[] = $c;

    // Body Pages
    $wrapped = wordwrap(str_replace(["\r\n", "\r"], "\n", (string) $bodyText), 84, "\n", true);
    $lines = explode("\n", $wrapped);
    $chunks = array_chunk($lines, 44);
    if (empty($chunks)) $chunks = [['(No body text)']];

    foreach ($chunks as $pIdx => $chunk) {
        $b = "BT\n/F2 11 Tf 72 760 Td (" . pdf_escape_text(($meta['subject'] ?? 'Assignment') . ' — Page ' . ($pIdx + 2)) . ") Tj\n";
        $b .= "/F1 10.5 Tf 0 -24 Td\n";
        foreach ($chunk as $ln) {
            $b .= "(" . pdf_escape_text($ln) . ") Tj 0 -15 Td\n";
        }
        $b .= "ET\n";
        $pages[] = $b;
    }

    // Assemble PDF objects
    $objs = [];
    $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $pageObjIds = [];
    $nextId = 5; // 3 = F1 Helvetica, 4 = F2 Helvetica-Bold
    $objs[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objs[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";

    foreach ($pages as $stream) {
        $pId = $nextId++;
        $cId = $nextId++;
        $pageObjIds[] = "{$pId} 0 R";
        $objs[$pId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$cId} 0 R >>";
        $objs[$cId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
    }
    $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageObjIds) . "] /Count " . count($pageObjIds) . " >>";
    ksort($objs);

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objs as $id => $content) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "{$id} 0 obj\n{$content}\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objs); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";
    return $pdf;
}

/**
 * Generates a valid OOXML .docx binary string using PHP ZipArchive.
 */
function generate_assignment_docx(array $meta, $bodyText)
{
    if (!class_exists('ZipArchive')) {
        return null;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'cc_docx_');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        return null;
    }

    $xmlEsc = fn($v) => htmlspecialchars((string) $v, ENT_XML1, 'UTF-8');
    $p = fn($text, $bold = false, $size = 22) =>
        '<w:p><w:r><w:rPr>' . ($bold ? '<w:b/>' : '') . '<w:sz w:val="' . (int) $size . '"/></w:rPr><w:t xml:space="preserve">' . $xmlEsc($text) . '</w:t></w:r></w:p>';

    $docBody = '';
    $docBody .= $p('MINHAJ UNIVERSITY LAHORE', true, 32);
    $docBody .= $p('[ University Logo Placeholder ]', false, 20);
    $docBody .= $p('', false, 22);
    $docBody .= $p($meta['topic'] ?? 'Assignment Submission', true, 28);
    $docBody .= $p('Course / Subject: ' . ($meta['subject'] ?? 'N/A'), false, 22);
    $docBody .= $p('Instructor: ' . ($meta['teacher'] ?? 'TBA'), false, 22);
    $docBody .= $p('Submitted By: ' . ($meta['student_name'] ?? ''), false, 22);
    $docBody .= $p('Roll Number: ' . ($meta['roll_no'] ?? ''), false, 22);
    $docBody .= $p('Program / Section: ' . ($meta['section'] ?? 'BSCS'), false, 22);
    $docBody .= $p('Date: ' . date('F j, Y'), false, 22);
    $docBody .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';

    foreach (preg_split('/\r\n|\r|\n/', (string) $bodyText) as $line) {
        $docBody .= $p($line, false, 22);
    }

    $documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
        . $docBody
        . '<w:sectPr/></w:body></w:document>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '</Types>';

    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>';

    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('word/document.xml', $documentXml);
    $zip->close();

    $binary = file_get_contents($tmp);
    @unlink($tmp);
    return $binary;
}
