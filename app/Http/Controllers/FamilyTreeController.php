<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FamilyTreeBuilder;
use App\Support\PersonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FamilyTreeController extends Controller
{
    public function __construct(
        private readonly FamilyTreeBuilder $builder,
        private readonly PersonResponse $people
    ) {}

    public function show(Request $request)
    {
        /** @var User $actor */
        $actor = $request->user();

        $payload = DB::transaction(fn () => [
            'message' => 'Silsilah berdasarkan anggota yang sedang login',
            'data' => $this->builder->build($actor),
            'meta' => [
                'authenticated_member_id' => (int) $actor->getKey(),
                'subtree_root_id' => (int) $actor->getKey(),
            ],
        ]);

        return response()->json($payload);
    }

    public function count(Request $request)
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json([
            'message' => 'Jumlah anggota pada subtree pengguna yang sedang login',
            'data' => [
                'root' => $this->people->present($actor),
                'total_members' => $this->builder->countMembers($actor),
            ],
        ]);
    }
}
