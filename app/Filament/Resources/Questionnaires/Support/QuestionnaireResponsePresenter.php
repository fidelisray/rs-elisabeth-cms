<?php

declare(strict_types=1);

namespace App\Filament\Resources\Questionnaires\Support;

use App\Models\QuestionnaireResponse;
use App\Support\QuestionnaireDefinition;
use Illuminate\Support\Carbon;

/**
 * Helper presentasi halaman detail Kuesioner Kepuasan (IGD, Rawat Jalan, Rawat Inap):
 * menghitung skor Likert 1-4, persentase kepuasan positif, distribusi skala, dan warna semantik.
 */
class QuestionnaireResponsePresenter
{
    public static function serviceLabel(QuestionnaireResponse $record): string
    {
        $service = QuestionnaireResponse::TYPES[$record->questionnaire_type] ?? (string) $record->questionnaire_type;

        return __('Kuesioner :service', ['service' => $service]);
    }

    public static function serviceInitials(QuestionnaireResponse $record): string
    {
        return match ((string) $record->questionnaire_type) {
            'igd' => 'IG',
            'rawat-jalan' => 'RJ',
            'rawat-inap' => 'RI',
            default => 'KK',
        };
    }

    public static function formatDateTime(?Carbon $timestamp, string $format = 'd M Y, H:i'): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $locale = app()->getLocale() === 'en' ? 'en' : 'id';

        return $timestamp->copy()->timezone($timezone)->locale($locale)->translatedFormat($format);
    }

    public static function scoreForAnswer(mixed $answer): ?int
    {
        if (! is_string($answer)) {
            return null;
        }

        $trimmed = trim($answer);
        if ($trimmed === '') {
            return null;
        }

        foreach (QuestionnaireDefinition::SCALES as $scaleLabels) {
            $index = array_search($trimmed, $scaleLabels, true);
            if ($index !== false) {
                return (int) $index + 1;
            }
        }

        return null;
    }

    public static function toneForScore(?int $score): string
    {
        return match ($score) {
            4 => 'success',
            3 => 'info',
            2 => 'warning',
            1 => 'danger',
            default => 'gray',
        };
    }

    public static function formatDecimal(float $value): string
    {
        $decimalSeparator = app()->getLocale() === 'en' ? '.' : ',';

        return number_format($value, 2, $decimalSeparator, '');
    }

    /**
     * @return list<array{
     *     number: int,
     *     code: string,
     *     question: string,
     *     answer: string,
     *     score: ?int,
     *     tone: string
     * }>
     */
    public static function formattedAnswers(QuestionnaireResponse $record): array
    {
        $ratings = is_array($record->ratings) ? $record->ratings : [];
        $rows = [];
        $index = 1;

        foreach ($ratings as $code => $answer) {
            $answerText = is_scalar($answer) ? trim((string) $answer) : '-';
            $score = self::scoreForAnswer($answerText);

            $rows[] = [
                'number' => $index,
                'code' => (string) $code,
                'question' => QuestionnaireDefinition::label((string) $code),
                'answer' => $answerText !== '' ? $answerText : '-',
                'score' => $score,
                'tone' => self::toneForScore($score),
            ];

            $index++;
        }

        return $rows;
    }

    /**
     * @return array{
     *     average_score: float,
     *     average_label: string,
     *     positive_count: int,
     *     answered_count: int,
     *     positive_percent: int,
     *     tone: string,
     *     distribution: list<array{score: int, label: string, count: int, percent: int}>
     * }
     */
    public static function scoreSummary(QuestionnaireResponse $record): array
    {
        $answers = self::formattedAnswers($record);
        $counts = [4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $scoredTotal = 0;
        $scoreSum = 0;
        $positiveCount = 0;

        foreach ($answers as $row) {
            $score = $row['score'];
            if ($score === null || ! isset($counts[$score])) {
                continue;
            }

            $counts[$score]++;
            $scoredTotal++;
            $scoreSum += $score;

            if ($score >= 3) {
                $positiveCount++;
            }
        }

        $average = $scoredTotal > 0 ? round($scoreSum / $scoredTotal, 2) : 0.0;
        $positivePercent = $scoredTotal > 0 ? (int) round(($positiveCount / $scoredTotal) * 100) : 0;

        $tone = match (true) {
            $scoredTotal === 0 => 'gray',
            $average >= 3.25 => 'success',
            $average >= 2.50 => 'info',
            $average >= 1.75 => 'warning',
            default => 'danger',
        };

        $labels = [
            4 => __('Skor 4 (Sangat Baik)'),
            3 => __('Skor 3 (Baik)'),
            2 => __('Skor 2 (Kurang)'),
            1 => __('Skor 1 (Sangat Kurang)'),
        ];

        $distribution = [];
        foreach ($labels as $score => $label) {
            $count = $counts[$score];
            $distribution[] = [
                'score' => $score,
                'label' => $label,
                'count' => $count,
                'percent' => $scoredTotal > 0 ? (int) round(($count / $scoredTotal) * 100) : 0,
            ];
        }

        return [
            'average_score' => $average,
            'average_label' => self::formatDecimal($average),
            'max_label' => self::formatDecimal(4.0),
            'positive_count' => $positiveCount,
            'answered_count' => $scoredTotal,
            'positive_percent' => $positivePercent,
            'tone' => $tone,
            'distribution' => $distribution,
        ];
    }
}
