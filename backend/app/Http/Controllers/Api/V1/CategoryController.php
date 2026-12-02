<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Category::query()->forUser($request->user());

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        if (! $request->boolean('include_archived')) {
            $query->active();
        }

        $categories = $query
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $this->assertUniqueActiveName(
            $request->user()->id,
            $request->validated('type'),
            $request->validated('name'),
        );

        $maxSort = Category::query()
            ->forUser($request->user())
            ->where('type', $request->validated('type'))
            ->max('sort_order');

        $category = Category::query()->create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
            'sort_order' => (int) $maxSort + 1,
        ]);

        return (new CategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateCategoryRequest $request, string $id): CategoryResource
    {
        $category = $this->findOwned($request, $id);

        if ($request->filled('name')) {
            $this->assertUniqueActiveName(
                $request->user()->id,
                $category->type,
                $request->validated('name'),
                $category->id,
            );
        }

        $category->update($request->validated());

        return new CategoryResource($category->fresh());
    }

    public function archive(Request $request, string $id): CategoryResource
    {
        $category = $this->findOwned($request, $id);

        if ($category->type === 'expense' && strcasecmp($category->name, 'Others') === 0) {
            throw ValidationException::withMessages([
                'category' => ['The Others expense category cannot be archived.'],
            ]);
        }

        if ($category->archived_at === null) {
            $category->forceFill(['archived_at' => now()])->save();
        }

        return new CategoryResource($category->fresh());
    }

    public function unarchive(Request $request, string $id): CategoryResource
    {
        $category = $this->findOwned($request, $id);

        if ($category->archived_at !== null) {
            $this->assertUniqueActiveName(
                $request->user()->id,
                $category->type,
                $category->name,
                $category->id,
            );

            $category->forceFill(['archived_at' => null])->save();
        }

        return new CategoryResource($category->fresh());
    }

    private function findOwned(Request $request, string $id): Category
    {
        return Category::query()
            ->forUser($request->user())
            ->whereKey($id)
            ->firstOrFail();
    }

    private function assertUniqueActiveName(string $userId, string $type, string $name, ?string $ignoreId = null): void
    {
        $exists = Category::query()
            ->forUser($userId)
            ->active()
            ->where('type', $type)
            ->whereRaw('lower(name) = ?', [strtolower($name)])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['A category with this name already exists for this type.'],
            ]);
        }
    }
}
