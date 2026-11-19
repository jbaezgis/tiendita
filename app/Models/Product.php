<?php

namespace App\Models;

use App\Enums\TaxType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Product extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $fillable = [
        'code',
        'barcode',
        'name',
        'presentation',
        'description',
        'price',
        'cost',
        'tax_type',
        'price_includes_tax',
        'track_inventory',
        'stock',
        'min_stock',
        'max_per_order',
        'specifications',
        'product_category_id',
        'brand_id',
        'is_active',
        'is_featured',
    ];

    /**
     * Mismos valores por defecto que la tabla, para que un producto recién creado en memoria
     * calcule bien el precio sin tener que recargarlo.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tax_type' => 'itbis_18',
        'price_includes_tax' => true,
        'track_inventory' => false,
        'stock' => 0,
        'min_stock' => 0,
        'is_featured' => false,
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'cost' => 'decimal:2',
            'tax_type' => TaxType::class,
            'price_includes_tax' => 'boolean',
            'track_inventory' => 'boolean',
            'stock' => 'integer',
            'min_stock' => 'integer',
            'max_per_order' => 'integer',
            'specifications' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images')
            ->singleFile()
            ->useDisk('public');

        $this->addMediaCollection('gallery')
            ->useDisk('public');
    }

    /**
     * Miniatura WebP para el catálogo: las imágenes del editor son PNG de hasta 1600 px.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->format('webp')
            ->fit(Fit::Contain, 480, 480)
            ->background('#ffffff')
            ->nonQueued();
    }

    /**
     * Productos que el integrante puede ver en la tienda.
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeLowStock(Builder $query): void
    {
        $query->where('track_inventory', true)->whereColumn('stock', '<=', 'min_stock');
    }

    /**
     * Filtros del listado del admin; los usa también la exportación.
     *
     * @param  array{search?: ?string, category?: int|string|null, brand?: int|string|null, status?: ?string}  $filters
     */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $query
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%");
                });
            })
            ->when($filters['category'] ?? null, fn (Builder $query, $category) => $query->where('product_category_id', $category))
            ->when($filters['brand'] ?? null, fn (Builder $query, $brand) => $brand === 'none'
                ? $query->whereNull('brand_id')
                : $query->where('brand_id', $brand))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => match ($status) {
                'active' => $query->where('is_active', true),
                'inactive' => $query->where('is_active', false),
                'featured' => $query->where('is_featured', true),
                'low_stock' => $query->lowStock(),
                'out_of_stock' => $query->where('track_inventory', true)->where('stock', '<=', 0),
                'no_cost' => $query->whereNull('cost'),
                'no_image' => $query->whereDoesntHave('media', fn (Builder $media) => $media->where('collection_name', 'images')),
                default => $query,
            });
    }

    public function taxRate(): float
    {
        return ($this->tax_type ?? TaxType::Itbis18)->rate();
    }

    /**
     * Precio que paga el integrante (ITBIS incluido).
     */
    public function finalPrice(): float
    {
        $price = (float) $this->price;

        return $this->price_includes_tax ? $price : round($price * (1 + $this->taxRate()), 2);
    }

    /**
     * Precio sin ITBIS.
     */
    public function basePrice(): float
    {
        $price = (float) $this->price;

        return $this->price_includes_tax ? round($price / (1 + $this->taxRate()), 2) : $price;
    }

    public function taxAmount(): float
    {
        return round($this->finalPrice() - $this->basePrice(), 2);
    }

    /**
     * Margen sobre la base sin ITBIS; null si no hay costo registrado.
     */
    public function marginPercent(): ?float
    {
        $base = $this->basePrice();

        if ($this->cost === null || $base <= 0) {
            return null;
        }

        return round(($base - (float) $this->cost) / $base * 100, 1);
    }

    public function isOutOfStock(): bool
    {
        return $this->track_inventory && $this->stock <= 0;
    }

    public function isLowStock(): bool
    {
        return $this->track_inventory && $this->stock > 0 && $this->stock <= $this->min_stock;
    }

    /**
     * Máximo de unidades que un integrante puede pedir ahora: el menor entre la existencia
     * (si se controla) y el tope por pedido. Null = sin tope.
     */
    public function maxOrderableQuantity(): ?int
    {
        $limits = array_filter([
            $this->track_inventory ? max(0, $this->stock) : null,
            $this->max_per_order,
        ], fn ($limit) => $limit !== null);

        return $limits === [] ? null : min($limits);
    }

    /**
     * URL de la imagen principal. Con 'thumb' usa la miniatura si ya existe (las imágenes
     * subidas antes de las miniaturas no la tienen).
     */
    public function mainImageUrl(string $conversion = ''): string
    {
        $media = $this->getFirstMedia('images');

        if (! $media) {
            return '';
        }

        return $conversion !== '' && $media->hasGeneratedConversion($conversion)
            ? $media->getUrl($conversion)
            : $media->getUrl();
    }

    /**
     * @return Collection<int, Media>
     */
    public function galleryImages()
    {
        return $this->getMedia('gallery');
    }
}
