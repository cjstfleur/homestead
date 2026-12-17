<?php

namespace App\Models;

use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A privately stored document. Each target is an explicit, property-scoped
 * foreign key rather than a polymorphic type, so the database enforces that
 * the document and its target share a property.
 *
 * A document belongs to exactly one project, contractor or quote. A quote
 * document without a version is a request document; one with a version is an
 * original of that version, and each version keeps its own stored files.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $project_id
 * @property int|null $contractor_id
 * @property int|null $quote_id
 * @property int|null $quote_version_id
 * @property int|null $uploaded_by_id
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $disk
 * @property string $storage_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    /**
     * Content types a browser can display without running uploaded code.
     */
    public const array PREVIEWABLE_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    protected static function booted(): void
    {
        static::saving(function (Attachment $attachment): void {
            $targets = array_filter([$attachment->project_id, $attachment->contractor_id, $attachment->quote_id]);

            if (count($targets) !== 1 || ($attachment->quote_version_id !== null && $attachment->quote_id === null)) {
                throw new LogicException('A document belongs to exactly one project, contractor or quote.');
            }
        });
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Contractor, $this> */
    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    /** @return BelongsTo<Quote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /** @return BelongsTo<QuoteVersion, $this> */
    public function quoteVersion(): BelongsTo
    {
        return $this->belongsTo(QuoteVersion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    public function isPreviewable(): bool
    {
        return in_array($this->mime_type, self::PREVIEWABLE_TYPES, true);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'project_id' => 'integer',
            'contractor_id' => 'integer',
            'quote_id' => 'integer',
            'quote_version_id' => 'integer',
        ];
    }
}
