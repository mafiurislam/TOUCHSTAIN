<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\InventoryLog;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    /**
     * Display a listing of products with filters
     */
    public function index(Request $request)
    {
        $query = Product::with(['category', 'subCategory'])->orderByDesc('id');

        if ($request->filled('search')) {
            $s = trim($request->input('search'));
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                  ->orWhere('sku', 'like', "%{$s}%")
                  ->orWhere('barcode', 'like', "%{$s}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->input('category_id'));
        }

        if ($request->filled('stock_status')) {
            $st = $request->input('stock_status');
            if ($st === 'low') {
                $query->where('total_stock', '>', 0)->where('total_stock', '<=', 10);
            } elseif ($st === 'out') {
                $query->where('total_stock', '<=', 0);
            } elseif ($st === 'in') {
                $query->where('total_stock', '>', 10);
            }
        }

        $products = $query->paginate(15)->withQueryString();
        $categories = Category::where('parent_id', 0)->with('children')->get();
        $brands = Brand::where('status', true)->get();
        $activeCoupons = Coupon::where('status', 1)->orderBy('code')->get();

        return view('admin.products.index', compact('products', 'categories', 'brands', 'activeCoupons'));
    }

    /**
     * Show form to create new product
     */
    public function create()
    {
        $categories = Category::where('parent_id', 0)->with('children')->get();
        $brands = Brand::where('status', true)->get();
        $activeCoupons = Coupon::where('status', 1)->orderBy('code')->get();

        return view('admin.products.create', compact('categories', 'brands', 'activeCoupons'));
    }

    /**
     * Store new product in database
     */
    public function store(Request $request)
    {
        if ($errRedirect = $this->checkPhpUploadOverflow($request)) {
            return $errRedirect;
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|integer',
            'sub_category_id' => 'nullable|integer',
            'brand_id' => 'nullable|integer',
            'capacity' => 'required|numeric|min:0.01',
            'unit' => 'required|string|max:50',
            'mrp' => 'nullable|numeric|min:0',
            'price' => 'required|numeric|min:0',
            'total_stock' => 'required|integer|min:0',
            'description' => 'nullable|string',
            'sku' => 'nullable|string|unique:products,sku',
            'barcode' => 'nullable|string',
            'thumbnail_image' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif,bmp,avif|max:20480',
            'images' => 'nullable|array',
            'images.*' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif,bmp,avif|max:20480',
            'video' => 'nullable|file|mimetypes:video/mp4,video/webm,video/ogg,video/quicktime,video/x-m4v,video/x-msvideo,video/x-matroska,application/octet-stream|max:102400',
            'video_thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif,bmp,avif|max:20480',
        ]);

        if ($request->hasFile('video')) {
            $vExt = strtolower((string) $request->file('video')->getClientOriginalExtension());
            if ($vExt && !in_array($vExt, ['mp4', 'webm', 'ogg', 'mov', 'm4v', 'avi', 'mkv'], true)) {
                return back()->withInput()->withErrors(['video' => 'Video must be a valid MP4, WebM, MOV, M4V, OGG, AVI, or MKV file.']);
            }
        }

        $imagesList = [];
        if ($request->hasFile('thumbnail_image') && $request->file('thumbnail_image')->isValid()) {
            $thumbFile = $request->file('thumbnail_image');
            $thumbExt = strtolower($thumbFile->getClientOriginalExtension() ?: 'jpg');
            $thumbName = $this->generateUniqueMediaFilename('thumb', $thumbExt);
            $this->saveUploadedProductImage($thumbFile, $thumbName);
            $imagesList[] = $thumbName;
        }

        if ($request->hasFile('images')) {
            foreach ((array) $request->file('images') as $file) {
                if ($file && $file->isValid()) {
                    $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                    $filename = $this->generateUniqueMediaFilename('img', $ext);
                    $this->saveUploadedProductImage($file, $filename);
                    $imagesList[] = $filename;
                }
            }
        }
        $imagesList = array_values(array_unique(array_filter($imagesList, fn($img) => $img && $img !== 'place_holder.png')));
        if (empty($imagesList)) {
            $imagesList = ['place_holder.png'];
        }

        $videoFilename = null;
        if ($request->hasFile('video') && $request->file('video')->isValid()) {
            $vfile = $request->file('video');
            $vExt = strtolower($vfile->getClientOriginalExtension() ?: 'mp4');
            $videoFilename = $this->generateUniqueMediaFilename('video', $vExt);
            $this->saveUploadedProductVideo($vfile, $videoFilename);
        }

        $videoThumbFilename = null;
        if ($request->hasFile('video_thumbnail') && $request->file('video_thumbnail')->isValid()) {
            $vtfile = $request->file('video_thumbnail');
            $vtExt = strtolower($vtfile->getClientOriginalExtension() ?: 'jpg');
            $videoThumbFilename = $this->generateUniqueMediaFilename('vthumb', $vtExt);
            $this->saveUploadedProductImage($vtfile, $videoThumbFilename);
        }

        $price = (float)$validated['price'];
        $originalPrice = isset($validated['mrp']) && $validated['mrp'] !== '' && $validated['mrp'] !== null ? (float)$validated['mrp'] : null;
        $sku = !empty($validated['sku']) ? $validated['sku'] : 'TS-' . strtoupper(Str::random(6));
        $catIds = [['id' => (string)$validated['category_id'], 'position' => 1]];
        if (!empty($validated['sub_category_id'])) {
            $catIds[] = ['id' => (string)$validated['sub_category_id'], 'position' => 2];
        }

        $product = Product::create([
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']),
            'category_id' => $validated['category_id'],
            'sub_category_id' => $validated['sub_category_id'] ?? null,
            'category_ids' => $catIds,
            'brand_id' => $validated['brand_id'] ?? null,
            'price' => $price,
            'mrp' => $originalPrice,
            'discount' => 0,
            'discount_type' => 'amount',
            'total_stock' => (int)$validated['total_stock'],
            'capacity' => (float)$validated['capacity'],
            'unit' => trim($validated['unit']),
            'description' => $validated['description'] ?? '',
            'sku' => $sku,
            'barcode' => $validated['barcode'] ?? '890' . rand(100000000, 999999999),
            'image' => $imagesList,
            'video' => $videoFilename,
            'video_thumbnail' => $videoThumbFilename,
            'is_featured' => $request->boolean('is_featured'),
            'is_best_seller' => $request->boolean('is_best_seller'),
            'is_new_arrival' => $request->boolean('is_new_arrival'),
            'status' => $request->boolean('status', true),
            'meta_title' => $request->input('meta_title'),
            'meta_description' => $request->input('meta_description'),
            'bulk_min_qty' => (int)$request->input('bulk_min_qty', 5),
            'bulk_price' => $request->filled('bulk_price') ? (float)$request->input('bulk_price') : null,
            'coupon_id' => $request->filled('coupon_id') ? (int)$request->input('coupon_id') : null,
            'coupon_code' => $request->filled('coupon_id') ? (Coupon::where('id', $request->input('coupon_id'))->value('code')) : null,
        ]);

        // Record Initial Inventory Log
        InventoryLog::create([
            'product_id' => $product->id,
            'type' => 'stock_in',
            'quantity' => (int)$validated['total_stock'],
            'current_stock' => (int)$validated['total_stock'],
            'notes' => 'Initial stock on product creation',
            'user_id' => auth()->id(),
        ]);

        AuditLog::record('Products', 'Create Product', "Created product [#{$product->id}] {$product->name}");

        return redirect()->route('admin.products')->with('success', "Product '{$product->name}' successfully added!");
    }

    /**
     * Show form to edit product
     */
    public function edit($id)
    {
        $product = Product::findOrFail($id);
        $categories = Category::where('parent_id', 0)->with('children')->get();
        $brands = Brand::where('status', true)->get();
        $activeCoupons = Coupon::where('status', 1)->orderBy('code')->get();

        return view('admin.products.edit', compact('product', 'categories', 'brands', 'activeCoupons'));
    }

    /**
     * Update product in database
     */
    public function update(Request $request, $id)
    {
        if ($errRedirect = $this->checkPhpUploadOverflow($request)) {
            return $errRedirect;
        }

        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|integer',
            'sub_category_id' => 'nullable|integer',
            'brand_id' => 'nullable|integer',
            'capacity' => 'required|numeric|min:0.01',
            'unit' => 'required|string|max:50',
            'mrp' => 'nullable|numeric|min:0',
            'price' => 'required|numeric|min:0',
            'total_stock' => 'required|integer|min:0',
            'description' => 'nullable|string',
            'sku' => 'nullable|string|unique:products,sku,' . $product->id,
            'barcode' => 'nullable|string',
            'thumbnail_image' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif,bmp,avif|max:20480',
            'images' => 'nullable|array',
            'images.*' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif,bmp,avif|max:20480',
            'video' => 'nullable|file|mimetypes:video/mp4,video/webm,video/ogg,video/quicktime,video/x-m4v,video/x-msvideo,video/x-matroska,application/octet-stream|max:102400',
            'video_thumbnail' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif,bmp,avif|max:20480',
        ]);

        if ($request->hasFile('video')) {
            $vExt = strtolower((string) $request->file('video')->getClientOriginalExtension());
            if ($vExt && !in_array($vExt, ['mp4', 'webm', 'ogg', 'mov', 'm4v', 'avi', 'mkv'], true)) {
                return back()->withInput()->withErrors(['video' => 'Video must be a valid MP4, WebM, MOV, M4V, OGG, AVI, or MKV file.']);
            }
        }

        // Preserve existing images safely (never accidentally drop existing gallery items)
        $imagesList = $product->images_list;

        if ($request->boolean('keep_images_submitted') && $request->has('keep_images')) {
            $keep = array_map('strval', (array) $request->input('keep_images', []));
            $imagesList = array_values(array_filter($imagesList, fn($img) => in_array((string) $img, $keep, true)));
        }

        if ($request->hasFile('thumbnail_image') && $request->file('thumbnail_image')->isValid()) {
            $thumbFile = $request->file('thumbnail_image');
            $thumbExt = strtolower($thumbFile->getClientOriginalExtension() ?: 'jpg');
            $thumbName = $this->generateUniqueMediaFilename('thumb', $thumbExt);
            $this->saveUploadedProductImage($thumbFile, $thumbName);
            // Put new Main Thumbnail at index 0 while keeping all existing gallery photos
            array_unshift($imagesList, $thumbName);
        }

        if ($request->hasFile('images')) {
            $imagesList = array_values(array_filter($imagesList, fn($img) => $img && $img !== 'place_holder.png'));
            foreach ((array) $request->file('images') as $file) {
                if ($file && $file->isValid()) {
                    $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                    $filename = $this->generateUniqueMediaFilename('img', $ext);
                    $this->saveUploadedProductImage($file, $filename);
                    $imagesList[] = $filename;
                }
            }
        }

        $imagesList = array_values(array_unique(array_filter($imagesList, fn($img) => $img && $img !== 'place_holder.png')));
        if (empty($imagesList)) {
            $imagesList = ['place_holder.png'];
        }

        // Handle video upload / explicit removal — save new file BEFORE deleting old one
        $videoFilename = $product->video;
        $videoThumbFilename = $product->video_thumbnail;

        if ($request->boolean('remove_video')) {
            $oldVid = $product->video;
            $oldVThumb = $product->video_thumbnail;
            $videoFilename = null;
            $videoThumbFilename = null;
            if ($oldVid) {
                $this->deleteProductVideoFile($oldVid, $product->id);
            }
            if ($oldVThumb) {
                $this->deleteProductImageFileIfUnused($oldVThumb, $product->id);
            }
        }

        if ($request->hasFile('video') && $request->file('video')->isValid()) {
            $oldVid = $product->video;
            $vfile = $request->file('video');
            $vExt = strtolower($vfile->getClientOriginalExtension() ?: 'mp4');
            $videoFilename = $this->generateUniqueMediaFilename('video', $vExt);
            $this->saveUploadedProductVideo($vfile, $videoFilename);
            if ($oldVid && $oldVid !== $videoFilename) {
                $this->deleteProductVideoFile($oldVid, $product->id);
            }
        }

        if ($request->hasFile('video_thumbnail') && $request->file('video_thumbnail')->isValid()) {
            $oldVThumb = $product->video_thumbnail;
            $vtfile = $request->file('video_thumbnail');
            $vtExt = strtolower($vtfile->getClientOriginalExtension() ?: 'jpg');
            $videoThumbFilename = $this->generateUniqueMediaFilename('vthumb', $vtExt);
            $this->saveUploadedProductImage($vtfile, $videoThumbFilename);
            if ($oldVThumb && $oldVThumb !== $videoThumbFilename) {
                $this->deleteProductImageFileIfUnused($oldVThumb, $product->id);
            }
        }

        $oldStock = (int)$product->total_stock;
        $newStock = (int)$validated['total_stock'];
        $price = (float)$validated['price'];
        $originalPrice = isset($validated['mrp']) && $validated['mrp'] !== '' && $validated['mrp'] !== null ? (float)$validated['mrp'] : null;
        $catIds = [['id' => (string)$validated['category_id'], 'position' => 1]];
        if (!empty($validated['sub_category_id'])) {
            $catIds[] = ['id' => (string)$validated['sub_category_id'], 'position' => 2];
        }

        $product->update([
            'name' => $validated['name'],
            'category_id' => $validated['category_id'],
            'sub_category_id' => $validated['sub_category_id'] ?? null,
            'category_ids' => $catIds,
            'brand_id' => $validated['brand_id'] ?? null,
            'price' => $price,
            'mrp' => $originalPrice,
            'discount' => 0,
            'discount_type' => 'amount',
            'total_stock' => $newStock,
            'capacity' => (float)$validated['capacity'],
            'unit' => trim($validated['unit']),
            'description' => $validated['description'] ?? '',
            'sku' => $validated['sku'] ?? $product->sku,
            'barcode' => $validated['barcode'] ?? $product->barcode,
            'image' => $imagesList,
            'video' => $videoFilename,
            'video_thumbnail' => $videoThumbFilename,
            'is_featured' => $request->boolean('is_featured'),
            'is_best_seller' => $request->boolean('is_best_seller'),
            'is_new_arrival' => $request->boolean('is_new_arrival'),
            'status' => $request->boolean('status', true),
            'meta_title' => $request->input('meta_title'),
            'meta_description' => $request->input('meta_description'),
            'bulk_min_qty' => (int)$request->input('bulk_min_qty', 5),
            'bulk_price' => $request->filled('bulk_price') ? (float)$request->input('bulk_price') : null,
            'coupon_id' => $request->filled('coupon_id') ? (int)$request->input('coupon_id') : null,
            'coupon_code' => $request->filled('coupon_id') ? (Coupon::where('id', $request->input('coupon_id'))->value('code')) : null,
        ]);

        // If stock changed manually, log it
        if ($oldStock !== $newStock) {
            $diff = $newStock - $oldStock;
            InventoryLog::create([
                'product_id' => $product->id,
                'type' => $diff > 0 ? 'stock_in' : 'stock_out',
                'quantity' => abs($diff),
                'current_stock' => $newStock,
                'notes' => "Manual stock adjustment in Edit Product ({$diff})",
                'user_id' => auth()->id(),
            ]);
        }

        AuditLog::record('Products', 'Update Product', "Updated product [#{$product->id}] {$product->name}");

        return redirect()->route('admin.products')->with('success', "Product '{$product->name}' updated successfully!");
    }

    /**
     * Delete a single image from a product's gallery
     */
    public function deleteImage(Request $request, $id)
    {
        $product = Product::findOrFail($id);
        $imageName = (string) $request->input('image_name');

        if (empty($imageName)) {
            return response()->json(['success' => false, 'message' => 'Image name is required.'], 422);
        }

        $current = is_array($product->image) ? $product->image : [];
        $newGallery = [];
        $found = false;

        foreach ($current as $img) {
            if ($img === $imageName && !$found) {
                $found = true;
                $this->deleteProductImageFileIfUnused($img, $product->id);
                continue;
            }
            $newGallery[] = $img;
        }

        $product->update([
            'image' => array_values($newGallery),
        ]);

        try {
            AuditLog::record('Products', 'Delete Product Image', "Removed image '{$imageName}' from product [#{$product->id}] {$product->name}");
        } catch (\Throwable $e) {
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Image removed successfully from product gallery.',
                'remaining_count' => count($newGallery),
                'remaining_images' => $newGallery,
            ]);
        }

        return back()->with('success', "Image removed from product gallery.");
    }

    /**
     * Delete the product video and thumbnail
     */
    public function deleteVideo(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        if ($product->video) {
            $this->deleteProductVideoFile($product->video, $product->id);
        }
        if ($product->video_thumbnail) {
            $this->deleteProductImageFileIfUnused($product->video_thumbnail, $product->id);
        }

        $product->update([
            'video' => null,
            'video_thumbnail' => null,
        ]);

        try {
            AuditLog::record('Products', 'Delete Product Video', "Removed video from product [#{$product->id}] {$product->name}");
        } catch (\Throwable $e) {
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Product video removed successfully.',
            ]);
        }

        return back()->with('success', "Product video removed successfully.");
    }

    /**
     * Generate a guaranteed collision-free media filename for concurrent multi-file uploads.
     */
    protected function generateUniqueMediaFilename(string $prefix, string $ext): string
    {
        $cleanExt = preg_replace('/[^a-z0-9]/i', '', $ext) ?: 'bin';
        return date('Y-m-d') . '-' . $prefix . '-' . str_replace('.', '', uniqid('', true)) . '-' . Str::lower(Str::random(5)) . '.' . strtolower($cleanExt);
    }

    /**
     * Detect if PHP rejected part or all of an upload (post_max_size / upload_max_filesize) before Laravel validation.
     */
    protected function checkPhpUploadOverflow(Request $request)
    {
        $contentLength = (int) ($request->server('CONTENT_LENGTH') ?? 0);
        $postMax = $this->parseIniSizeBytes((string) ini_get('post_max_size'));
        if ($contentLength > 0 && $postMax > 0 && $contentLength > $postMax && empty($_POST) && empty($_FILES)) {
            $postLimit = ini_get('post_max_size') ?: '8M';
            return back()
                ->withInput()
                ->withErrors(['video' => "Total upload size exceeds server limit ({$postLimit}). Please upload smaller files or upload images and video separately."]);
        }

        foreach (['thumbnail_image', 'video', 'video_thumbnail'] as $field) {
            if (isset($_FILES[$field]) && !empty($_FILES[$field]['name'])) {
                $err = $_FILES[$field]['error'] ?? UPLOAD_ERR_OK;
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                    $maxLimit = ini_get('upload_max_filesize') ?: '2M';
                    return back()
                        ->withInput()
                        ->withErrors([$field => "Uploaded {$field} exceeds server file upload limit ({$maxLimit})."]);
                }
            }
        }

        if (isset($_FILES['images']['error']) && is_array($_FILES['images']['error'])) {
            foreach ($_FILES['images']['error'] as $idx => $err) {
                if (!empty($_FILES['images']['name'][$idx]) && ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE)) {
                    $name = $_FILES['images']['name'][$idx];
                    $maxLimit = ini_get('upload_max_filesize') ?: '2M';
                    return back()
                        ->withInput()
                        ->withErrors(['images' => "Gallery image '{$name}' exceeds server file upload limit ({$maxLimit})."]);
                }
            }
        }

        return null;
    }

    protected function parseIniSizeBytes(string $size): int
    {
        $size = trim($size);
        if ($size === '' || $size === '0') {
            return 0;
        }
        $unit = strtolower(substr($size, -1));
        $num = (float) $size;
        return match ($unit) {
            'g' => (int) ($num * 1024 * 1024 * 1024),
            'm' => (int) ($num * 1024 * 1024),
            'k' => (int) ($num * 1024),
            default => (int) $num,
        };
    }

    /**
     * Save uploaded product image to public/storage/product and mirror to storage/app/public/product and storage/product.
     */
    protected function saveUploadedProductImage($file, string $filename): void
    {
        $primaryDir = public_path('storage/product');
        if (!is_dir($primaryDir)) {
            @mkdir($primaryDir, 0755, true);
        }
        $file->move($primaryDir, $filename);
        $primaryFull = $primaryDir . DIRECTORY_SEPARATOR . $filename;

        foreach ([storage_path('app/public/product'), base_path('storage/product')] as $mirrorDir) {
            if (realpath($mirrorDir) !== realpath($primaryDir)) {
                if (!is_dir($mirrorDir)) {
                    @mkdir($mirrorDir, 0755, true);
                }
                @copy($primaryFull, $mirrorDir . DIRECTORY_SEPARATOR . $filename);
            }
        }
    }

    /**
     * Delete physical image file if not used by any other product and not a seed asset.
     */
    protected function deleteProductImageFileIfUnused(?string $filename, ?int $ignoreProductId = null): void
    {
        if (!$filename || $filename === 'place_holder.png' || str_starts_with($filename, 'http')) {
            return;
        }
        // Never delete default demo/seed photos
        if (str_starts_with($filename, 'touchstains-')) {
            return;
        }

        $stillUsed = Product::where('id', '!=', $ignoreProductId ?? 0)
            ->where('image', 'like', "%{$filename}%")
            ->exists();

        if ($stillUsed) {
            return;
        }

        foreach ([
            public_path('storage/product/' . $filename),
            storage_path('app/public/product/' . $filename),
            base_path('storage/product/' . $filename),
        ] as $fullPath) {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    /**
     * Save uploaded product video to public/storage/product/videos and mirror.
     */
    protected function saveUploadedProductVideo($file, string $filename): void
    {
        $primaryDir = public_path('storage/product/videos');
        if (!is_dir($primaryDir)) {
            @mkdir($primaryDir, 0755, true);
        }
        $file->move($primaryDir, $filename);
        $primaryFull = $primaryDir . DIRECTORY_SEPARATOR . $filename;

        foreach ([storage_path('app/public/product/videos'), base_path('storage/product/videos')] as $mirrorDir) {
            if (realpath($mirrorDir) !== realpath($primaryDir)) {
                if (!is_dir($mirrorDir)) {
                    @mkdir($mirrorDir, 0755, true);
                }
                @copy($primaryFull, $mirrorDir . DIRECTORY_SEPARATOR . $filename);
            }
        }
    }

    /**
     * Delete physical video file if not used by any other product.
     */
    protected function deleteProductVideoFile(?string $filename, ?int $ignoreProductId = null): void
    {
        if (!$filename || str_starts_with($filename, 'http')) {
            return;
        }

        $stillUsed = Product::where('id', '!=', $ignoreProductId ?? 0)
            ->where('video', $filename)
            ->exists();

        if ($stillUsed) {
            return;
        }

        foreach ([
            public_path('storage/product/videos/' . $filename),
            storage_path('app/public/product/videos/' . $filename),
            base_path('storage/product/videos/' . $filename),
        ] as $fullPath) {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    /**
     * Delete product safely
     */
    public function destroy($id)
    {
        $product = Product::findOrFail($id);
        $name = $product->name;
        $product->delete();

        AuditLog::record('Products', 'Delete Product', "Deleted product [#{$id}] {$name}");

        return back()->with('success', "Product '{$name}' was deleted successfully.");
    }

    /**
     * Export products to CSV
     */
    public function exportCsv()
    {
        $products = Product::with('category')->get();
        $filename = "products_export_" . date('Y_m_d_His') . ".csv";

        $handle = fopen('php://memory', 'w');
        fputcsv($handle, ['ID', 'Name', 'SKU', 'Barcode', 'Category', 'Price', 'Stock', 'Unit', 'Status']);

        foreach ($products as $p) {
            fputcsv($handle, [
                $p->id,
                $p->name,
                $p->sku,
                $p->barcode,
                $p->category->name ?? 'N/A',
                $p->price,
                $p->total_stock,
                $p->unit,
                $p->status ? 'Active' : 'Inactive',
            ]);
        }

        fseek($handle, 0);
        return response()->streamDownload(function () use ($handle) {
            fpassthru($handle);
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Assign or remove coupon on a product directly from the product table
     */
    public function assignCoupon(Request $request, $id)
    {
        Product::ensureCouponColumns();
        $product = Product::findOrFail($id);

        $couponId = $request->input('coupon_id');
        if (!empty($couponId)) {
            $coupon = Coupon::find($couponId);
            if ($coupon) {
                $product->coupon_id = $coupon->id;
                $product->coupon_code = $coupon->code;
            } else {
                $product->coupon_id = null;
                $product->coupon_code = null;
            }
        } else {
            $product->coupon_id = null;
            $product->coupon_code = null;
        }

        $product->save();

        try {
            $action = $product->coupon_code ? "Assigned coupon [{$product->coupon_code}]" : "Removed coupon";
            AuditLog::record('Products', 'Set Coupon', "{$action} on product [#{$product->id}] {$product->name}");
        } catch (\Throwable $e) {
            // Ignore audit log error
        }

        $msg = $product->coupon_code
            ? "Coupon '{$product->coupon_code}' assigned to '{$product->name}' successfully! It will now be highlighted on the website."
            : "Coupon removed from '{$product->name}'.";

        return back()->with('success', $msg);
    }
}
