<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BrandKnowledgeRequest;
use App\Http\Requests\BrandMediaUploadRequest;
use App\Models\Workspace;
use App\Services\Brand\BrandKnowledgeService;
use App\Services\Brand\BrandMediaLibraryService;
use App\Services\Brand\IndustryProfileRegistry;
use App\Services\Brand\StyleProfileExtractorService;
use App\Services\Brand\WebsiteBrandScannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

class BrandKnowledgeController extends Controller
{
    public function __construct(
        protected BrandKnowledgeService $brandKnowledgeService,
        protected IndustryProfileRegistry $industryRegistry
    ) {}

    /**
     * GET /api/v1/brand-knowledge/industries
     * Danh sách cấu hình tất cả Industry Profiles được hỗ trợ.
     */
    public function industries(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Lấy danh sách hồ sơ ngành nghề (Industry Profiles) thành công.',
            'data' => array_values($this->industryRegistry->allProfiles()),
        ]);
    }

    /**
     * POST /api/v1/brand-knowledge/detect-industry
     * Tự động phân loại ngành nghề từ thông tin doanh nghiệp nhập vào.
     */
    public function detectIndustry(Request $request): JsonResponse
    {
        $industryKey = $this->industryRegistry->detectIndustry($request->all());
        $profile = $this->industryRegistry->getProfile($industryKey);

        return response()->json([
            'success' => true,
            'message' => 'Phân loại hồ sơ ngành nghề thành công.',
            'data' => [
                'industry_key' => $industryKey,
                'industry_profile' => $profile,
            ],
        ]);
    }

    /**
     * GET /api/v1/brand-knowledge
     * Danh sách hồ sơ tri thức thương hiệu của Workspace.
     */
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $websiteId = $request->query('website_id') ? (int) $request->query('website_id') : null;
        $filters = [
            'search' => $request->query('search'),
            'tone_of_voice' => $request->query('tone_of_voice'),
        ];

        $items = $this->brandKnowledgeService->listForWebsite($workspace, $websiteId, $filters);

        return response()->json([
            'success' => true,
            'message' => 'Lấy danh sách hồ sơ tri thức thương hiệu thành công.',
            'data' => $items,
        ]);
    }

    /**
     * POST /api/v1/brand-knowledge
     * Tạo hồ sơ tri thức thương hiệu mới.
     */
    public function store(BrandKnowledgeRequest $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);

        try {
            $kb = $this->brandKnowledgeService->createBrandKnowledge(
                workspace: $workspace,
                websiteId: (int) $request->input('website_id'),
                data: $request->validated(),
                actor: $request->user()
            );

            return response()->json([
                'success' => true,
                'message' => 'Tạo hồ sơ tri thức thương hiệu thành công.',
                'data' => $kb,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            Log::error('BrandKnowledge store failed: '.$e->getMessage(), [
                'exception' => $e,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi tạo hồ sơ thương hiệu: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/v1/brand-knowledge/{id}
     * Chi tiết một hồ sơ tri thức thương hiệu.
     */
    public function show(Request $request, int|string $id): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $kb = $this->brandKnowledgeService->getById($workspace, (int) $id);

        if (! $kb) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy hồ sơ tri thức thương hiệu.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Lấy chi tiết hồ sơ thương hiệu thành công.',
            'data' => $kb,
        ]);
    }

    /**
     * PUT /api/v1/brand-knowledge/{id}
     * Cập nhật hồ sơ tri thức thương hiệu.
     */
    public function update(BrandKnowledgeRequest $request, int|string $id): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $kb = $this->brandKnowledgeService->getById($workspace, (int) $id);

        if (! $kb) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy hồ sơ tri thức thương hiệu để cập nhật.',
            ], 404);
        }

        try {
            $updated = $this->brandKnowledgeService->updateBrandKnowledge(
                kb: $kb,
                data: $request->validated(),
                actor: $request->user()
            );

            return response()->json([
                'success' => true,
                'message' => 'Cập nhật hồ sơ tri thức thương hiệu thành công.',
                'data' => $updated,
            ]);
        } catch (Throwable $e) {
            Log::error('BrandKnowledge update failed: '.$e->getMessage(), [
                'exception' => $e,
                'id' => $id,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi cập nhật hồ sơ: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * DELETE /api/v1/brand-knowledge/{id}
     * Xóa một hồ sơ tri thức thương hiệu.
     */
    public function destroy(Request $request, int|string $id): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $kb = $this->brandKnowledgeService->getById($workspace, (int) $id);

        if (! $kb) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy hồ sơ tri thức thương hiệu để xóa.',
            ], 404);
        }

        try {
            $this->brandKnowledgeService->deleteBrandKnowledge($kb);

            return response()->json([
                'success' => true,
                'message' => 'Xóa hồ sơ tri thức thương hiệu thành công.',
            ]);
        } catch (Throwable $e) {
            Log::error('BrandKnowledge delete failed: '.$e->getMessage(), [
                'exception' => $e,
                'id' => $id,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi xóa hồ sơ: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/brand-knowledge/{id}/set-default
     * Đặt hồ sơ làm mặc định cho Website.
     */
    public function setDefault(Request $request, int|string $id): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $kb = $this->brandKnowledgeService->getById($workspace, (int) $id);

        if (! $kb) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy hồ sơ tri thức thương hiệu.',
            ], 404);
        }

        try {
            $updated = $this->brandKnowledgeService->setDefault($kb);

            return response()->json([
                'success' => true,
                'message' => 'Đã đặt hồ sơ này làm mặc định thành công.',
                'data' => $updated,
            ]);
        } catch (Throwable $e) {
            Log::error('BrandKnowledge setDefault failed: '.$e->getMessage(), [
                'exception' => $e,
                'id' => $id,
                'workspace_id' => $workspace->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi máy chủ khi đặt làm mặc định: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/brand-knowledge/inject-context
     * Sinh văn bản context hoặc inject vào Prompt sẵn có.
     */
    public function injectContext(Request $request): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);

        $validator = Validator::make($request->all(), [
            'website_id' => 'required|integer',
            'brand_knowledge_id' => 'nullable|integer',
            'prompt' => 'nullable|string',
        ], [
            'website_id.required' => 'Mã định danh Website là bắt buộc.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $websiteId = (int) $request->input('website_id');
        $brandKnowledgeId = $request->input('brand_knowledge_id') ? (int) $request->input('brand_knowledge_id') : null;
        $prompt = $request->input('prompt');

        $contextText = $this->brandKnowledgeService->buildPromptContext($websiteId, $brandKnowledgeId);

        $finalPrompt = null;
        if (! empty($prompt)) {
            $finalPrompt = $this->brandKnowledgeService->injectIntoPrompt(
                prompt: $prompt,
                website: $websiteId,
                brandKnowledgeId: $brandKnowledgeId
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Tạo ngữ cảnh thương hiệu thành công.',
            'data' => [
                'context_text' => $contextText,
                'injected_prompt' => $finalPrompt ?? $contextText,
            ],
        ]);
    }

    /**
     * POST /api/v1/brand-knowledge/validate-taboo
     * Kiểm tra nội dung văn bản xem có chứa từ cấm kỵ (Taboo Words) của thương hiệu không.
     */
    public function validateTaboo(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'website_id' => 'required|integer',
            'content' => 'required|string',
            'brand_knowledge_id' => 'nullable|integer',
        ], [
            'website_id.required' => 'Mã định danh Website là bắt buộc.',
            'content.required' => 'Nội dung cần kiểm tra là bắt buộc.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu không hợp lệ.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $websiteId = (int) $request->input('website_id');
        $content = (string) $request->input('content');
        $brandKnowledgeId = $request->input('brand_knowledge_id') ? (int) $request->input('brand_knowledge_id') : null;

        $audit = $this->brandKnowledgeService->validateContentAgainstTaboo($content, $websiteId, $brandKnowledgeId);

        return response()->json([
            'success' => true,
            'message' => $audit['clean'] ? 'Nội dung an toàn, không chứa từ cấm kỵ.' : 'Phát hiện từ ngữ cấm kỵ trong nội dung.',
            'data' => $audit,
        ]);
    }

    /**
     * POST /api/v1/brand-knowledge/scan-website
     * Quick Business Onboarding: quét website doanh nghiệp và tự động tổng hợp Brand Knowledge.
     */
    public function scanWebsite(Request $request, WebsiteBrandScannerService $scanner): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'website_url' => ['required', 'string', 'max:500'],
            'brand_name' => ['nullable', 'string', 'max:200'],
            'main_products_services' => ['nullable', 'string', 'max:1000'],
            'industry_hint' => ['nullable', 'string', 'max:150'],
            'content_goal' => ['nullable', 'string', 'max:300'],
            'target_audience' => ['nullable', 'string', 'max:300'],
            'save_profile' => ['nullable', 'boolean'],
            'website_id' => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu đầu vào chưa hợp lệ.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $workspace = $this->resolveWorkspace($request);

        try {
            $result = $scanner->scanWebsite($workspace, $validator->validated(), $request->user());

            return response()->json([
                'success' => true,
                'message' => ! empty($result['brand_knowledge'])
                    ? 'Đã quét website và tạo Hồ sơ Doanh nghiệp thành công.'
                    : 'Đã quét dữ liệu website thành công. Vui lòng kiểm tra và lưu hồ sơ.',
                'data' => $result,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            Log::warning('BrandKnowledgeController::scanWebsite failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Không thể quét website: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * POST /api/v1/brand-knowledge/extract-style
     * Copy Văn Phong (Style Cloning): trích xuất Style Blueprint từ 1-3 link bài viết mẫu.
     */
    public function extractStyle(Request $request, StyleProfileExtractorService $extractor): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'urls' => ['required', 'array', 'min:1', 'max:3'],
            'urls.*' => ['required', 'string', 'max:500'],
            'brand_knowledge_id' => ['nullable', 'integer'],
            'style_name' => ['nullable', 'string', 'max:150'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng nhập từ 1 đến 3 đường dẫn bài viết mẫu hợp lệ.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $workspace = $this->resolveWorkspace($request);
        $data = $validator->validated();

        try {
            $result = $extractor->extractFromUrls(
                workspace: $workspace,
                urls: $data['urls'],
                brandKnowledgeId: isset($data['brand_knowledge_id']) ? (int) $data['brand_knowledge_id'] : null,
                styleName: $data['style_name'] ?? null
            );

            return response()->json([
                'success' => true,
                'message' => 'Đã phân tích và trích xuất khuôn văn phong (Style Blueprint) thành công.',
                'data' => $result,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            Log::warning('BrandKnowledgeController::extractStyle failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Không thể phân tích bài viết mẫu: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * GET /api/v1/brand-knowledge/{id}/media?pool=brand|stock|ai|all
     * Danh sách kho hình ảnh doanh nghiệp (hỗ trợ cả 3 kho: thực tế, Unsplash/Stock, Gemini AI).
     */
    public function listMedia(Request $request, int $id, BrandMediaLibraryService $mediaLibrary): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $poolParam = strtolower(trim((string) $request->query('pool', '')));

        try {
            if ($poolParam === 'all') {
                $pools = $mediaLibrary->listAllPools($workspace, $id);

                return response()->json([
                    'success' => true,
                    'message' => 'Lấy đầy đủ 3 kho hình ảnh doanh nghiệp thành công.',
                    'data' => $pools,
                ]);
            }

            $pool = BrandMediaLibraryService::normalizePool($poolParam !== '' ? $poolParam : null);
            $items = $mediaLibrary->list($workspace, $id, $pool);

            return response()->json([
                'success' => true,
                'message' => 'Lấy kho hình ảnh doanh nghiệp thành công.',
                'data' => $items,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }

    /**
     * POST /api/v1/brand-knowledge/{id}/media
     * Tải lên 1 hoặc nhiều hình ảnh vào kho được chọn (`brand` | `stock` | `ai`), tự nén WebP sắc nét và chống lưu trùng.
     */
    public function uploadMedia(BrandMediaUploadRequest $request, int $id, BrandMediaLibraryService $mediaLibrary): JsonResponse
    {
        $workspace = $this->resolveWorkspace($request);
        $pool = BrandMediaLibraryService::normalizePool($request->input('pool'));

        try {
            $files = $request->file('images', []);
            $result = $mediaLibrary->upload(
                workspace: $workspace,
                brandKnowledgeId: $id,
                files: is_array($files) ? $files : [$files],
                defaultAlt: $request->input('alt'),
                defaultCaption: $request->input('caption'),
                pool: $pool
            );

            $uploadedCount = count($result['uploaded']);
            $skippedCount = count($result['skipped_duplicates'] ?? []);
            $msg = $skippedCount > 0
                ? "Đã tải lên {$uploadedCount} ảnh (nén WebP), bỏ qua {$skippedCount} ảnh trùng đã tồn tại trong kho."
                : "Đã tải lên và nén WebP {$uploadedCount} hình ảnh vào kho dự án.";

            return response()->json([
                'success' => true,
                'message' => $msg,
                'data' => $result,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::error('BrandKnowledge uploadMedia failed: '.$e->getMessage(), ['brand_knowledge_id' => $id, 'pool' => $pool]);

            return response()->json(['success' => false, 'message' => 'Không thể tải hình ảnh lên: '.$e->getMessage()], 500);
        }
    }

    /**
     * PATCH /api/v1/brand-knowledge/{id}/media
     * Cập nhật Alt / Caption cho 1 ảnh trong kho (`brand` | `stock` | `ai`).
     */
    public function updateMedia(Request $request, int $id, BrandMediaLibraryService $mediaLibrary): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'pool' => ['nullable', 'string', 'in:brand,stock,ai'],
            'local_path' => ['nullable', 'string', 'max:500'],
            'source_url' => ['nullable', 'string', 'max:1000'],
            'alt' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:300'],
        ]);

        if ($validator->fails() || (trim((string) $request->input('local_path', '')) === '' && trim((string) $request->input('source_url', '')) === '')) {
            return response()->json([
                'success' => false,
                'message' => 'Dữ liệu cập nhật ảnh không hợp lệ.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $workspace = $this->resolveWorkspace($request);
        $data = $validator->validated();
        $pool = BrandMediaLibraryService::normalizePool($data['pool'] ?? null);

        try {
            $library = $mediaLibrary->updateItem(
                workspace: $workspace,
                brandKnowledgeId: $id,
                localPath: (string) ($data['local_path'] ?? ''),
                attributes: [
                    'alt' => $data['alt'] ?? '',
                    'caption' => $data['caption'] ?? '',
                ],
                pool: $pool,
                sourceUrl: $data['source_url'] ?? null
            );

            return response()->json([
                'success' => true,
                'message' => 'Đã cập nhật thông tin hình ảnh.',
                'data' => $library,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }

    /**
     * DELETE /api/v1/brand-knowledge/{id}/media
     * Xóa 1 hình ảnh khỏi kho (`brand` | `stock` | `ai`).
     */
    public function deleteMedia(Request $request, int $id, BrandMediaLibraryService $mediaLibrary): JsonResponse
    {
        $localPath = trim((string) ($request->input('local_path') ?: $request->query('local_path', '')));
        $sourceUrl = trim((string) ($request->input('source_url') ?: $request->query('source_url', '')));
        if ($localPath === '' && $sourceUrl === '') {
            return response()->json(['success' => false, 'message' => 'Thiếu đường dẫn hình ảnh cần xóa.'], 422);
        }

        $workspace = $this->resolveWorkspace($request);
        $pool = BrandMediaLibraryService::normalizePool((string) ($request->input('pool') ?: $request->query('pool', '')));

        try {
            $library = $mediaLibrary->deleteItem($workspace, $id, $localPath, $pool, $sourceUrl !== '' ? $sourceUrl : null);

            return response()->json([
                'success' => true,
                'message' => 'Đã xóa hình ảnh khỏi kho dự án.',
                'data' => $library,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }

    /**
     * Xác định Workspace từ Request context hoặc Header/User.
     */
    protected function resolveWorkspace(Request $request): Workspace
    {
        /** @var Workspace|null $workspace */
        $workspace = $request->attributes->get('current_workspace');

        if (! $workspace) {
            $workspaceId = $request->header('X-Workspace-Id')
                ?: $request->query('workspace_id')
                ?: $request->user()?->default_workspace_id;

            if ($workspaceId) {
                $workspace = Workspace::find((int) $workspaceId);
            }
        }

        if (! $workspace && $request->user()) {
            $workspace = $request->user()->workspaces()->wherePivot('is_active', true)->first();
        }

        if (! $workspace) {
            abort(404, 'Không tìm thấy Không gian làm việc (Workspace) hợp lệ.');
        }

        return $workspace;
    }
}
