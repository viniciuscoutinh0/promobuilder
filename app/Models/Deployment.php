<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DeploymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One change of what the published app serves. A null version means the app was taken offline.
 */
final class Deployment extends Model
{
    /** @use HasFactory<DeploymentFactory> */
    use HasFactory;
}
