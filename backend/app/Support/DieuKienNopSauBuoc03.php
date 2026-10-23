<?php

namespace App\Support;

use App\Models\HoSoDuHoc;

// One shared gate for timeline, manual submission and checklist submission.
class DieuKienNopSauBuoc03
{
    public function completed(HoSoDuHoc $file): bool
    {
        return QuyTrinhBuoc03::review($file)['hoan_thanh'];
    }

    public function check(HoSoDuHoc $file, ?string $submittedAt = null): void
    {
        QuyTrinhBuoc03::requireComplete($file, $submittedAt);
    }
}
