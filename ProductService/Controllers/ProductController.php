<?php

namespace ProductService\Controllers;

use App\Http\Controllers\Controller;
use ProductService\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ProductController extends Controller
{
    // 1. Lấy danh sách + Tìm kiếm theo tên (?search=...)
    public function index(Request $request)
    {
        $query = Product::query();

        if ($request->filled('search')) {
            $query->where('name', 'LIKE', '%' . $request->search . '%');
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->orderBy('id', 'desc')->get()
        ], 200);
    }

    // 2. Thêm trái cây mới
    public function store(Request $request)
    {
        $validated = $request->validate([
    'name' => 'required|string|max:255',
    'price_per_kg' => 'required|numeric|min:0',
    'origin' => 'nullable|string|max:255',
    'description' => 'nullable|string',
    'image_url' => 'nullable|string', // <-- Thêm dòng này
]);

        $product = Product::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Thêm trái cây thành công',
            'data' => $product
        ], 201);
    }

    // 3. Xem chi tiết 1 trái cây
    public function show($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json(['status' => 'error', 'message' => 'Không tìm thấy trái cây'], 404);
        }

        return response()->json(['status' => 'success', 'data' => $product], 200);
    }

    // 4. Cập nhật trái cây
    public function update(Request $request, $id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json(['status' => 'error', 'message' => 'Không tìm thấy trái cây'], 404);
        }

        $validated = $request->validate([
    'name' => 'sometimes|required|string|max:255',
    'price_per_kg' => 'sometimes|required|numeric|min:0',
    'origin' => 'nullable|string|max:255',
    'description' => 'nullable|string',
    'image_url' => 'nullable|string', // <-- Thêm dòng này
]);

        $product->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Cập nhật thành công',
            'data' => $product
        ], 200);
    }

    // 5. Xóa trái cây
    public function destroy($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json(['status' => 'error', 'message' => 'Không tìm thấy trái cây'], 404);
        }

        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Xóa trái cây thành công'
        ], 200);
    }



public function import(Request $request)
{
    $request->validate([
        'file' => 'required|file|mimes:csv,txt|max:2048',
    ]);

    $handle = fopen($request->file('file')->getRealPath(), 'r');
    if (!$handle) {
        return response()->json([
            'message' => 'Không thể đọc file CSV.',
        ], 422);
    }

    $firstLine = fgets($handle);
    if ($firstLine === false) {
        fclose($handle);
        return response()->json([
            'message' => 'File CSV rỗng.',
        ], 422);
    }

    $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    rewind($handle);

    $rawHeader = fgetcsv($handle, 0, $delimiter);
    if (!$rawHeader) {
        fclose($handle);
        return response()->json([
            'message' => 'Không đọc được dòng tiêu đề của file CSV.',
        ], 422);
    }

    $headerMap = [];
    foreach ($rawHeader as $index => $col) {
        $cleanCol = strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $col)));
        if ($cleanCol !== '') {
            $headerMap[$cleanCol] = $index;
        }
    }

    $db = DB::connection('product_sqlite')->table('fruits');
    $now = now();

    $created = 0;
    $updated = 0;
    $skipped = 0;
    $errors = [];
    $rowNumber = 1;

    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        $rowNumber++;

        if (count(array_filter($row, fn($v) => trim((string) $v) !== '')) === 0) {
            continue;
        }

        $nameIdx        = $headerMap['name'] ?? 0;
        $priceIdx       = $headerMap['price_per_kg'] ?? ($headerMap['price'] ?? 1);
        $originIdx      = $headerMap['origin'] ?? 2;
        $descriptionIdx = $headerMap['description'] ?? 3;
        $imageIdx       = $headerMap['image_url'] ?? 4;

        $name        = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) ($row[$nameIdx] ?? '')));
        $rawPrice    = trim((string) ($row[$priceIdx] ?? ''));
        $origin      = trim((string) ($row[$originIdx] ?? ''));
        $description = trim((string) ($row[$descriptionIdx] ?? ''));
        $imageUrl    = trim((string) ($row[$imageIdx] ?? ''));

        $cleanPrice = str_replace([' ', 'đ', '₫', 'VNĐ', 'vnd'], '', $rawPrice);
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $cleanPrice)) {
            $cleanPrice = str_replace('.', '', $cleanPrice);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+$/', $cleanPrice)) {
            $cleanPrice = str_replace(',', '', $cleanPrice);
        } else {
            $cleanPrice = str_replace(',', '.', $cleanPrice);
        }

        if ($name === '' || $cleanPrice === '' || !is_numeric($cleanPrice) || (float) $cleanPrice <= 0) {
            $skipped++;
            $errors[] = "Dòng {$rowNumber}: thiếu tên hoặc giá không hợp lệ.";
            continue;
        }

        $payload = [
            'price_per_kg' => (float) $cleanPrice,
            'origin'       => $origin !== '' ? $origin : null,
            'description'  => $description !== '' ? $description : null,
            'image_url'    => $imageUrl !== '' ? $imageUrl : null,
            'updated_at'   => $now,
        ];

        $existing = DB::connection('product_sqlite')
            ->table('fruits')
            ->where('name', $name)
            ->first();

        if ($existing) {
            DB::connection('product_sqlite')
                ->table('fruits')
                ->where('id', $existing->id)
                ->update($payload);
            $updated++;
        } else {
            $db->insert(array_merge([
                'name'       => $name,
                'created_at' => $now,
            ], $payload));
            $created++;
        }
    }

    fclose($handle);

    return response()->json([
        'message' => 'Import hoàn tất.',
        'created' => $created,
        'updated' => $updated,
        'skipped' => $skipped,
        'errors'  => $errors,
    ]);
}
}