<?php

namespace App\Filament\Company\Clusters;

use Filament\Clusters\Cluster;

class Settings extends Cluster
{
    protected static ?string $slug = 'dokumen/pengaturan';

    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationLabel = 'Pengaturan perusahaan';

    protected static ?string $clusterBreadcrumb = 'Pengaturan';
}
