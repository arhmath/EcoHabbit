<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LevelResource;
use App\Models\Level;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LevelController extends Controller
{
    /**
     * Daftar seluruh tingkatan level beserta syarat minimum XP.
     */
    public function index(): AnonymousResourceCollection
    {
        $levels = Level::orderBy('level_number')->get();

        return LevelResource::collection($levels);
    }
}