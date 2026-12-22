<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Seller\StoreSellerRequest;
use App\Http\Requests\Api\Seller\UpdateSellerRequest;
use App\Http\Resources\SellerResource;
use App\Models\Seller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SellerController extends Controller
{
    // 1. متاح للجميع (لعرض المتاجر للعملاء بدون بيانات اليوزر الحساسة)
    public function index(): AnonymousResourceCollection
    {
        $sellers = Seller::latest()->paginate(15);

        return SellerResource::collection($sellers);
    }

    // 2. خاص بالأدمن فقط (يعرض المتاجر مع بيانات أصحاب الحسابات)
    public function adminIndex(): AnonymousResourceCollection
    {
        Gate::authorize('access-admin');

        $sellers = Seller::with('user')->latest()->paginate(15);

        return SellerResource::collection($sellers);
    }

    public function show(Seller $seller): SellerResource
    {
        // $seller->load('user');

        return new SellerResource($seller);
    }

    public function store(StoreSellerRequest $request): JsonResponse
    {
        $user = $request->user();
        if ($user->seller()->exists()) {
            return response()->json([
                'message' => 'You already have a seller profile.',
            ], 422);
        }
        Gate::authorize('create', Seller::class);
        $user = $request->user();
        if ($user->seller()->exists()) {
            return response()->json([
                'message' => 'You already have a seller profile.',
            ], 422);
        }

        $data = $request->validated();

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('sellers/logos', 'public');
        }

        $seller = DB::transaction(function () use ($user, $data) {
            $seller = $user->seller()->create($data);

            if ($user->isCustomer()) {
                $user->role = 'seller';
                $user->save();
            }

            return $seller;
        });

        return response()->json([
            'message' => 'Seller profile created successfully.',
            'data' => new SellerResource($seller),
        ], 201);
    }

    public function update(UpdateSellerRequest $request, Seller $seller): JsonResponse
    {
        Gate::authorize('update', $seller);
        // في دالة update() داخل SellerController
        $data = $request->validated();

        if ($request->hasFile('logo')) {
            if ($seller->logo) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($seller->logo);
            }
            $data['logo'] = $request->file('logo')->store('sellers/logos', 'public');
        }

        $seller->update($data);
        // $seller->update($request->validated());

        return response()->json([
            'message' => 'Seller profile updated successfully.',
            'data' => new SellerResource($seller),
        ]);
    }
}
