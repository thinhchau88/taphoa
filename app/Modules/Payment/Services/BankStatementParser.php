<?php

declare(strict_types=1);

namespace App\Modules\Payment\Services;

use App\Shared\Exceptions\BusinessException;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads a bank statement CSV. Header names are matched case-insensitively against English and
 * Vietnamese aliases, so exports from different banks can be used after saving as CSV.
 */
final class BankStatementParser
{
    public const MAX_ROWS = 1000;

    private const ALIASES = [
        'bank_reference' => ['bank_reference', 'reference', 'ref', 'trace', 'transaction_id', 'ma_giao_dich', 'so_tham_chieu', 'so_but_toan', 'ma_gd'],
        'transferred_at' => ['transferred_at', 'date', 'datetime', 'time', 'ngay', 'ngay_giao_dich', 'ngay_gio', 'thoi_gian'],
        'amount' => ['amount', 'credit', 'so_tien', 'ghi_co', 'tien_vao', 'so_tien_ghi_co'],
        'debit' => ['debit', 'ghi_no', 'tien_ra', 'so_tien_ghi_no'],
        'content' => ['content', 'description', 'memo', 'noi_dung', 'dien_giai', 'noi_dung_giao_dich'],
        'sender_name' => ['sender_name', 'sender', 'nguoi_chuyen', 'ten_nguoi_chuyen', 'ten_doi_tac'],
    ];

    /**
     * @return array{rows: list<array{line: int, raw: array<string, string>}>, columns: array<string, int>}
     */
    public function read(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new BusinessException('Không đọc được tệp sao kê.', 'bank.import_unreadable');
        }

        try {
            $first = fgets($handle);
            if ($first === false || trim($first) === '') {
                throw new BusinessException('Tệp sao kê trống.', 'bank.import_empty');
            }
            // Drop a UTF-8 BOM and pick the delimiter the file really uses.
            $first = preg_replace('/^\xEF\xBB\xBF/', '', $first) ?? $first;
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

            $header = array_map(fn (?string $h): string => $this->normaliseHeader((string) $h), str_getcsv($first, $delimiter, '"', ''));
            $columns = $this->mapColumns($header);

            foreach (['bank_reference', 'transferred_at', 'content'] as $required) {
                if (! isset($columns[$required])) {
                    throw new BusinessException("Thiếu cột bắt buộc \"{$required}\" trong tệp sao kê.", 'bank.import_missing_column');
                }
            }
            if (! isset($columns['amount'])) {
                throw new BusinessException('Thiếu cột số tiền (amount / so_tien / ghi_co).', 'bank.import_missing_column');
            }

            $rows = [];
            $line = 1;
            while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $line++;
                if ($data === [null] || (count($data) === 1 && trim((string) $data[0]) === '')) {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    throw new BusinessException('Tệp sao kê vượt quá '.self::MAX_ROWS.' dòng. Hãy chia nhỏ tệp.', 'bank.import_too_large');
                }

                $raw = [];
                foreach ($columns as $name => $index) {
                    $raw[$name] = trim((string) ($data[$index] ?? ''));
                }
                $rows[] = ['line' => $line, 'raw' => $raw];
            }

            return ['rows' => $rows, 'columns' => $columns];
        } finally {
            fclose($handle);
        }
    }

    /** "1.500.000", "1,500,000" and "1500000.00" all mean 1,500,000; anything else is invalid. */
    public function parseAmount(string $value): ?string
    {
        $value = trim(str_replace([' ', "\u{00A0}", '₫', 'đ', 'VND', 'vnd'], '', $value));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $value) === 1) {
            $value = str_replace(['.', ','], '', $value);
        } elseif (preg_match('/^\d+([.,]\d{1,2})?$/', $value) === 1) {
            $value = str_replace(',', '.', $value);
        } else {
            return null;
        }

        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : null;
    }

    /** Accepts Y-m-d, Y-m-d H:i[:s], d/m/Y and d/m/Y H:i[:s]; returns a string the shop time zone can parse. */
    public function parseDate(string $value): ?string
    {
        $value = trim($value);
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y', 'd-m-Y H:i:s', 'd-m-Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
            } catch (Throwable) {
                continue;
            }
            if ($date->format($format) === $value) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    private function normaliseHeader(string $header): string
    {
        $header = strtolower(trim($header));
        $header = strtr($header, [
            'à' => 'a', 'á' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a', 'è' => 'e', 'é' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e', 'ì' => 'i', 'í' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o', 'ù' => 'u', 'ú' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u', 'ỳ' => 'y', 'ý' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
            'đ' => 'd',
        ]);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $header), '_');
    }

    /**
     * @param  list<string>  $header
     * @return array<string, int>
     */
    private function mapColumns(array $header): array
    {
        $columns = [];
        foreach (self::ALIASES as $field => $aliases) {
            foreach ($header as $index => $name) {
                if (in_array($name, $aliases, true) && ! in_array($index, $columns, true)) {
                    $columns[$field] = $index;
                    break;
                }
            }
        }

        return $columns;
    }
}
