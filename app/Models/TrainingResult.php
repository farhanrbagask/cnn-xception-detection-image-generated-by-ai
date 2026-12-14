<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrainingResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'accuracy',
        'precision',
        'recall',
        'f1_score',
        'auc_roc',
        'confusion_matrix',
        'split_ratio'
    ];

    protected $casts = [
        'confusion_matrix' => 'array'
    ];

    /**
     * Isi confusion matrix: baris = label sebenarnya, kolom = tebakan (0 real, 1 fake).
     * Data lama tersimpan sebagai string JSON (ter-encode dua kali), data baru sudah array.
     *
     * @return array{tn:int, fp:int, fn:int, tp:int}
     */
    public function counts(): array
    {
        $cm = $this->confusion_matrix;
        $cm = is_array($cm) ? $cm : (json_decode((string) $cm, true) ?: []);

        return [
            'tn' => (int) ($cm[0][0] ?? 0),
            'fp' => (int) ($cm[0][1] ?? 0),
            'fn' => (int) ($cm[1][0] ?? 0),
            'tp' => (int) ($cm[1][1] ?? 0),
        ];
    }
}