<?php

return [
    // HP's official rules, approved 2026-10-22. Quantities/guidance remain per dossier.
    // Unknown catalog codes stay unresolved; never infer from another student's data.
    'quy_dinh' => [
        'CCCD' => ['dich_thuat' => true, 'cong_chung' => true],
        'HO_CHIEU' => ['dich_thuat' => false, 'cong_chung' => false],
        'HOC_BA' => ['dich_thuat' => true, 'cong_chung' => true],
        'BANG_TOT_NGHIEP' => ['dich_thuat' => true, 'cong_chung' => true],
        'GIAY_KHAI_SINH' => ['dich_thuat' => true, 'cong_chung' => true],
        'CHUNG_CHI_TOPIK' => ['dich_thuat' => false, 'cong_chung' => false],
        'CHUNG_MINH_TAI_CHINH' => ['dich_thuat' => false, 'cong_chung' => false],
        'XAC_NHAN_NGHE_NGHIEP_BO_ME' => ['dich_thuat' => true, 'cong_chung' => true],
        'XAC_NHAN_THONG_TIN_LUU_TRU' => ['dich_thuat' => true, 'cong_chung' => true],
        'DON_GIAI_TRINH' => ['dich_thuat' => true, 'cong_chung' => true],
    ],
    'bo_tem' => [
        'THPT' => [['HOC_BA', 'HOC_BA_THPT'], ['BANG_TOT_NGHIEP', 'BANG_TOT_NGHIEP_THPT']],
        'DAI_HOC' => [['BANG_DIEM_DAI_HOC'], ['BANG_TOT_NGHIEP_DAI_HOC']],
    ],
];
