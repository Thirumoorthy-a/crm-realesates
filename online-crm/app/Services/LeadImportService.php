<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class LeadImportService
{
    private const MAX_COLUMNS = 1001;

    public function import(UploadedFile $file, string $defaultSource, User $assignee, User $creator): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $rows = match ($extension) {
            'csv' => $this->parseCsv($file->getRealPath()),
            'xls' => $this->parseExcelXml($file->getRealPath()),
            'xlsx' => $this->parseXlsx($file->getRealPath()),
            default => throw new RuntimeException('Only CSV, XML-based XLS, and XLSX files are supported.'),
        };

        if ($rows === []) {
            throw new RuntimeException('The uploaded file is empty.');
        }

        $headers = array_map(fn ($header) => $this->normalizeHeader((string) $header), array_shift($rows));
        $indexes = $this->columnIndexes($headers);
        if ($indexes['name'] === null && $indexes['phone'] === null) {
            throw new RuntimeException('The first row must contain a name or phone column. Headers such as FULL_NAME and PHONE are supported.');
        }

        return DB::transaction(function () use ($rows, $indexes, $defaultSource, $assignee, $creator): array {
            $stats = ['imported' => 0, 'duplicates' => 0, 'invalid' => 0];
            $seenPhones = [];

            foreach ($rows as $row) {
                if (! array_filter($row, fn ($value) => trim((string) $value) !== '')) {
                    continue;
                }

                $value = fn (string $field): string => $indexes[$field] === null
                    ? ''
                    : trim((string) ($row[$indexes[$field]] ?? ''));
                $source = $this->normalizeSource($value('source')) ?? ($value('source') === '' ? $defaultSource : null);
                $inquiry = $value('inquiry');
                $company = $value('company');
                $address = $value('address');
                $details = array_filter([
                    $inquiry,
                    $company !== '' ? 'Company: '.$company : null,
                    $address !== '' ? 'Address: '.$address : null,
                ]);
                $lead = [
                    'name' => $value('name') !== '' ? $value('name') : null,
                    'phone' => $value('phone') !== '' ? $value('phone') : null,
                    'email' => $value('email') !== '' ? $value('email') : null,
                    'source' => $source,
                    'campaign' => $value('campaign') !== '' ? $value('campaign') : null,
                    'inquiry' => $details ? implode("\n", $details) : null,
                ];

                $validator = Validator::make($lead, [
                    'name' => ['nullable', 'string', 'max:150', 'required_without:phone'],
                    'phone' => ['nullable', 'string', 'max:40', 'required_without:name'],
                    'email' => ['nullable', 'email', 'max:254'],
                    'source' => ['required', 'string', 'in:'.implode(',', config('crm.sources'))],
                    'campaign' => ['nullable', 'string', 'max:200'],
                    'inquiry' => ['nullable', 'string', 'max:5000'],
                ]);
                if ($validator->fails()) {
                    $stats['invalid']++;

                    continue;
                }

                $normalizedPhone = $this->normalizePhone($lead['phone']);
                if ($normalizedPhone !== null) {
                    if (isset($seenPhones[$normalizedPhone]) || Lead::whereIn('phone_normalized', MobileNumber::variants($normalizedPhone))->exists()) {
                        if ($existing = Lead::whereIn('phone_normalized', MobileNumber::variants($normalizedPhone))->first()) {
                            DB::table('lead_enquiries')->insert(['lead_id' => $existing->id, 'source' => $lead['source'], 'campaign' => $lead['campaign'], 'metadata' => json_encode(['imported_by' => $creator->id]), 'created_at' => now(), 'updated_at' => now()]);
                        }
                        $stats['duplicates']++;

                        continue;
                    }
                    $seenPhones[$normalizedPhone] = true;
                }

                try {
                    app(LeadIntakeService::class)->create([
                        ...$lead,
                        'name' => $lead['name'] ?? '',
                        'phone' => $lead['phone'] ?? '',
                        'email' => $lead['email'] ?? '',
                        'campaign' => $lead['campaign'] ?? '',
                        'inquiry' => $lead['inquiry'] ?? '',
                        'phone_normalized' => $normalizedPhone,
                        'status' => 'New',
                        'team_id' => $assignee->team_id,
                        'assigned_user_id' => $assignee->id,
                        'created_by' => $creator->id,
                    ], $assignee, $creator);
                } catch (ValidationException $e) {
                    throw new RuntimeException('Nothing was imported. '.$assignee->name.' can hold '.$assignee->assignment_capacity.' open leads and the file has more than fit ('.$stats['imported'].' fit). Split the file across team members or raise the executive\'s lead capacity, then upload again.');
                }
                $stats['imported']++;
            }

            return $stats;
        });
    }

    public function normalizePhone(?string $phone): ?string
    {
        return MobileNumber::normalize($phone);
    }

    private function normalizeSource(string $source): ?string
    {
        $normalized = $this->normalizeHeader($source);
        if ($normalized === 'facebookleadads') {
            return 'Facebook Ads';
        }

        foreach (config('crm.sources') as $candidate) {
            if ($normalized === $this->normalizeHeader($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function normalizeHeader(string $header): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', preg_replace('/^\xEF\xBB\xBF/', '', $header)));
    }

    private function columnIndexes(array $headers): array
    {
        $aliases = [
            'name' => ['name', 'fullname', 'customername', 'leadname'],
            'phone' => ['phone', 'mobile', 'mobilenumber', 'phonenumber', 'contactnumber'],
            'email' => ['email', 'emailaddress'],
            'source' => ['source', 'leadsource'],
            'campaign' => ['campaign', 'campaignname'],
            'inquiry' => ['inquiry', 'message', 'requirement', 'notes'],
            'company' => ['company', 'companyname', 'businessname'],
            'address' => ['address', 'streetaddress', 'fulladdress'],
        ];
        $indexes = [];

        foreach ($aliases as $field => $names) {
            $indexes[$field] = null;
            foreach ($headers as $index => $header) {
                if (in_array($header, $names, true)) {
                    $indexes[$field] = $index;
                    break;
                }
            }
        }

        return $indexes;
    }

    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The CSV file could not be read.');
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return [];
            }
            $maxColumns = 1;
            $delimiter = ',';
            foreach ([',', "\t", ';', '|'] as $candidate) {
                $columns = count(str_getcsv($firstLine, $candidate, '"', ''));
                if ($columns > $maxColumns) {
                    $maxColumns = $columns;
                    $delimiter = $candidate;
                }
            }
            rewind($handle);
            $rows = [];
            while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                if ($rows === [] && isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
                }
                $rows[] = $row;
                $this->enforceRowLimit(count($rows));
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function parseExcelXml(string $path): array
    {
        $contents = file_get_contents($path);
        if ($contents === false || stripos($contents, '<!DOCTYPE') !== false || stripos($contents, '<!ENTITY') !== false) {
            throw new RuntimeException('The XLS file is unreadable or contains unsafe XML.');
        }
        $workbook = $this->loadXml($contents);
        if ($workbook->getName() !== 'Workbook') {
            throw new RuntimeException('Legacy binary XLS files are not supported. Save the workbook as XLSX or CSV.');
        }

        $worksheets = $workbook->xpath('//*[local-name()="Worksheet"]');
        $tables = $worksheets ? ($worksheets[0]->xpath('.//*[local-name()="Table"]') ?: []) : [];
        $rowNodes = $tables ? ($tables[0]->xpath('./*[local-name()="Row"]') ?: []) : [];
        $this->enforceRowLimit(count($rowNodes));

        $namespace = 'urn:schemas-microsoft-com:office:spreadsheet';
        $rows = [];
        $rowIndex = 0;
        foreach ($rowNodes as $rowNode) {
            $rowAttributes = $rowNode->attributes($namespace);
            $explicitRowIndex = (int) ($rowAttributes['Index'] ?? 0);
            if ($explicitRowIndex > 0) {
                $rowIndex = $explicitRowIndex - 1;
            }
            $row = [];
            $columnIndex = 0;
            foreach ($rowNode->xpath('./*[local-name()="Cell"]') ?: [] as $cell) {
                $attributes = $cell->attributes($namespace);
                $explicitColumnIndex = (int) ($attributes['Index'] ?? 0);
                if ($explicitColumnIndex > 0) {
                    $columnIndex = $explicitColumnIndex - 1;
                }
                $this->enforceColumnLimit($columnIndex);
                $data = $cell->xpath('./*[local-name()="Data"]');
                $row[$columnIndex] = $data ? trim((string) $data[0]) : '';
                $columnIndex++;
            }
            if ($row !== []) {
                ksort($row);
                $rows[$rowIndex] = array_values(array_replace(array_fill(0, max(array_keys($row)) + 1, ''), $row));
            }
            $rowIndex++;
        }

        return array_values($rows);
    }

    private function parseXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class) || ! function_exists('simplexml_load_string')) {
            throw new RuntimeException('Enable PHP ZIP and SimpleXML extensions to import XLSX files.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The XLSX workbook is invalid or damaged.');
        }

        try {
            if ($zip->numFiles > 1000) {
                throw new RuntimeException('The XLSX archive contains too many internal files.');
            }
            $uncompressedBytes = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if ($stat === false || str_contains($stat['name'], '..') || str_starts_with($stat['name'], '/')) {
                    throw new RuntimeException('The XLSX archive contains an invalid path.');
                }
                $uncompressedBytes += (int) $stat['size'];
                if ($uncompressedBytes > 20 * 1024 * 1024) {
                    throw new RuntimeException('Unpacked XLSX content must be 20 MB or smaller.');
                }
            }

            $workbook = $this->readXlsxXml($zip, 'xl/workbook.xml');
            $sheets = $workbook->xpath('//*[local-name()="sheet"]');
            if (! $sheets) {
                throw new RuntimeException('The XLSX workbook has no worksheet.');
            }
            $relationshipId = (string) ($sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
            $relationships = $this->readXlsxXml($zip, 'xl/_rels/workbook.xml.rels');
            $sheetPath = null;
            foreach ($relationships->xpath('//*[local-name()="Relationship"]') ?: [] as $relationship) {
                $attributes = $relationship->attributes();
                if ((string) ($attributes['Id'] ?? '') !== $relationshipId) {
                    continue;
                }
                $target = ltrim((string) ($attributes['Target'] ?? ''), '/');
                if (preg_match('/^xl\/worksheets\/[A-Za-z0-9_.-]+\.xml$/', $target)) {
                    $sheetPath = $target;
                } elseif (preg_match('/^worksheets\/[A-Za-z0-9_.-]+\.xml$/', $target)) {
                    $sheetPath = 'xl/'.$target;
                }
                break;
            }
            if ($sheetPath === null) {
                throw new RuntimeException('The first XLSX worksheet could not be located.');
            }

            $sharedStrings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                $shared = $this->readXlsxXml($zip, 'xl/sharedStrings.xml');
                foreach ($shared->xpath('//*[local-name()="si"]') ?: [] as $item) {
                    $parts = $item->xpath('.//*[local-name()="t"]') ?: [];
                    $sharedStrings[] = implode('', array_map(fn ($part) => (string) $part, $parts));
                }
            }

            $sheet = $this->readXlsxXml($zip, $sheetPath);
            $rowNodes = $sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];
            $this->enforceRowLimit(count($rowNodes));
            $rows = [];
            foreach ($rowNodes as $rowNode) {
                $row = [];
                foreach ($rowNode->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                    $attributes = $cell->attributes();
                    $reference = (string) ($attributes['r'] ?? '');
                    if (! preg_match('/^([A-Z]+)\d+$/i', $reference, $match)) {
                        continue;
                    }
                    $columnIndex = 0;
                    foreach (str_split(strtoupper($match[1])) as $letter) {
                        $columnIndex = $columnIndex * 26 + ord($letter) - 64;
                    }
                    $columnIndex--;
                    $this->enforceColumnLimit($columnIndex);
                    $type = (string) ($attributes['t'] ?? '');
                    if ($type === 'inlineStr') {
                        $parts = $cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') ?: [];
                        $value = implode('', array_map(fn ($part) => (string) $part, $parts));
                    } else {
                        $values = $cell->xpath('./*[local-name()="v"]');
                        $value = $values ? (string) $values[0] : '';
                        if ($type === 's' && isset($sharedStrings[(int) $value])) {
                            $value = $sharedStrings[(int) $value];
                        }
                    }
                    $row[$columnIndex] = $value;
                }
                if ($row !== []) {
                    ksort($row);
                    $rows[] = array_values(array_replace(array_fill(0, max(array_keys($row)) + 1, ''), $row));
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function readXlsxXml(ZipArchive $zip, string $path): SimpleXMLElement
    {
        $contents = $zip->getFromName($path);
        if ($contents === false || stripos($contents, '<!DOCTYPE') !== false || stripos($contents, '<!ENTITY') !== false) {
            throw new RuntimeException('The XLSX workbook is missing required content or contains unsafe XML.');
        }

        return $this->loadXml($contents);
    }

    private function loadXml(string $contents): SimpleXMLElement
    {
        $xml = simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        if ($xml === false) {
            throw new RuntimeException('The spreadsheet contains invalid XML.');
        }

        return $xml;
    }

    private function enforceRowLimit(int $count): void
    {
        if ($count > config('crm.max_import_rows') + 1) {
            throw new RuntimeException('Files may contain at most '.config('crm.max_import_rows').' data rows.');
        }
    }

    private function enforceColumnLimit(int $index): void
    {
        if ($index >= self::MAX_COLUMNS) {
            throw new RuntimeException('Spreadsheet rows may not contain more than '.self::MAX_COLUMNS.' columns.');
        }
    }
}
