<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

// finds the name of a barcode, so it does not have to be typed:
// first in your other store, then in Open Food Facts (a free product list).
// only the barcode number is sent there
class ProductNames
{
    public static function find(string $barcode): ?array
    {
        $own = Product::where('is_active', true)->whereIn('barcode', self::same($barcode))->first();
        if ($own) {
            return ['name' => $own->name, 'price' => (float) $own->unit_price, 'source' => 'store'];
        }

        // shop-made codes and QR codes are not in the list
        if (!preg_match('/^\d{8,14}$/', $barcode)) {
            return null;
        }

        $key = "product-name:$barcode";
        $name = Cache::get($key);
        if ($name === null) {
            $name = self::ask($barcode);
            if ($name === null) {
                return null; // no connection, ask again next time
            }
            Cache::put($key, $name, $name === '' ? now()->addDay() : now()->addDays(30));
        }

        return $name === '' ? null : ['name' => $name, 'price' => null, 'source' => 'online'];
    }

    // some scanners drop or add the first 0 of the same barcode (UPC-A and EAN-13)
    public static function same(string $code): array
    {
        $code = trim($code);
        if (preg_match('/^\d{12}$/', $code)) return [$code, '0' . $code];
        if (preg_match('/^0\d{12}$/', $code)) return [$code, substr($code, 1)];
        return [$code];
    }

    // '' = not in the list, null = could not ask
    private static function ask(string $barcode): ?string
    {
        try {
            // a connection that drops sometimes works the second time
            $response = Http::connectTimeout(2)->timeout(5)
                ->retry(3, 100, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->withUserAgent('product-name-lookup/1.0')
                ->get("https://world.openfoodfacts.org/api/v2/product/$barcode.json", ['fields' => 'product_name,brands,quantity']);
        } catch (Throwable) {
            return null;
        }

        if ($response->status() === 404) return '';
        if (!$response->successful()) return null;

        $product = $response->json('product');
        return is_array($product) ? self::clean($product) : '';
    }

    // "bear brand (w) milk" + "Bear Brand" + "33 g" = "Bear Brand Milk 33g"
    private static function clean(array $product): string
    {
        $text = fn ($field) => is_string($product[$field] ?? null)
            ? Str::squish(strip_tags(html_entity_decode($product[$field], ENT_QUOTES)))
            : '';

        $name = Str::squish(preg_replace('/\(\w\)/u', ' ', $text('product_name')));
        if ($name === '') return '';

        // all small or all big letters look bad, "33g" stays as it is
        if ($name === mb_strtolower($name) || $name === mb_strtoupper($name)) {
            $name = preg_replace_callback('/(?<![\w\'])\p{L}/u', fn ($m) => mb_strtoupper($m[0]), mb_strtolower($name));
        }

        // the brand in front, when its first word is not in the name yet
        $brand = trim(explode(',', $text('brands'))[0]);
        if ($brand !== '' && !Str::contains($name, explode(' ', $brand)[0], true)) {
            $name = "$brand $name";
        }

        // the size, when it is a real size and not in the name yet
        if (!preg_match('/\d\s*(g|kg|mg|ml|l|oz)\b/i', $name) && preg_match('/^(\d+(?:[.,]\d+)?)\s*(g|kg|ml|l)\b/i', $text('quantity'), $size)) {
            $name .= " $size[1]$size[2]";
        }

        return Str::limit($name, 100, '');
    }
}
