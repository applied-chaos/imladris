<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\ActionStatus;
use App\Findings\Support\SupportState;
use App\Models\PrincipalKind;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Course of Action. `status` is progress; `review_state` is whether the claim is accepted. */
#[TypeScript]
final class CourseOfActionData extends Data
{
    /**
     * @param  string|null  $owner  username
     * @param  string|null  $due  date, Y-m-d
     * @param  string|null  $done_at  UTC, set while status is done
     * @param  list<ActionTargetData>  $targets
     * @param  SupportState|null  $support  only a done action needs Support, so null for the other statuses
     * @param  bool  $overdue  due date passed and the action is planned or in progress
     * @param  list<TagData>  $tags
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $description,
        public string $description_html,
        public ActionStatus $status,
        public ?string $owner,
        public ?string $due,
        public ?string $done_at,
        #[DataCollectionOf(ActionTargetData::class)]
        public array $targets,
        public ?int $confidence,
        public ReviewState $review_state,
        public ?SupportState $support,
        public bool $overdue,
        public int $citation_count,
        public string $author,
        public PrincipalKind $author_kind,
        public string $recorded_at,
        public string $updated_at,
        public int $version,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
    ) {}
}
