<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Filament\Pages\Page;
use Filament\Forms;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class PosPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string $view = 'filament.pages.pos-page';
    protected static ?string $title = 'POS';

    public $items = [];
    public $total = 0;

    protected function getFormSchema(): array
    {
        return [
            Repeater::make('items')
                ->label('Cart')
                ->schema([
                    Select::make('product_id')
                        ->label('Product')
                        ->reactive()
                        ->searchable(['code', 'name'])
                        //->options(Product::pluck('name', 'id'))
                        ->getSearchResultsUsing(fn (string $search): array => Product::where('name', 'like', "{$search}%")
                            ->orWhere('code', 'like', "{$search}%")
                            ->limit(20)
                            ->pluck('name', 'id')
                            ->toArray())
                        ->getOptionLabelUsing(fn ($value): ?string => Product::find($value)?->name)
                        ->preload()
                        ->afterStateUpdated(function (callable $set, $state) {
                            $product = Product::find($state);
                            $price = $product?->price ?? 0;
                            $set('price', $price);
                            $set('subtotal', $price);
                        })
                        ->required(),
                    TextInput::make('quantity')
                        ->label('Quantity')
                        ->numeric()
                        ->default(1)
                        ->reactive()
                        ->afterStateUpdated(function (callable $set, callable $get) {
                            $price = $get('price');
                            $quantity = $get('quantity');
                            $set('subtotal', $price * $quantity);
                        })
                        ->required(),
                    TextInput::make('price')
                        ->label('Price')
                        ->numeric()
                        ->disabled(),
                    TextInput::make('subtotal')
                        ->label('Subtotal')
                        ->numeric()
                        ->disabled()
                        ->default(0),
                ])
                ->columns(4)
                ->required(),
            TextInput::make('total')
                ->label('Total Amount')
                ->numeric()
                ->disabled()
                ->default(0),
        ];
    }

    public function updatedItems()
    {
        $this->calculateTotal();
    }

    private function calculateTotal()
    {
        $this->total = collect($this->items)->sum('subtotal');
    }

    public function checkout()
    {   
        DB::beginTransaction();

        $tx_complete = false;

        $sale = Transaction::create([
            'type' => 2,
            'client_id' => 1,
            'amount' => $this->total,
        ]);


        foreach ($this->items as $item) {
            $product = Product::find($item['product_id']);
            if ($product && $product->quantity >= $item['quantity']) {
                TransactionItem::create([
                    'transaction_id' => $sale->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                ]);

                // Decrease product stock
                $product->decrement('quantity', $item['quantity']);

                // Clear the cart after checkout
                $this->items = [];
                $this->total = 0;

                $tx_complete = true;
            } else {
                $tx_complete = false;

                Notification::make()
                    ->title('Transaction canceled')
                    ->danger()
                    ->body("Insufficient stock: {$product->name}")
                    ->persistent()
                    ->send();

                DB::rollBack();
            }
        }

        if ($tx_complete) {
            Notification::make()
                ->title('Transaction completed')
                ->success()
                ->send();
        }

        DB::commit();
    }

}
