<?php

namespace App\Http\Controllers;

use App\Jobs\ExportBazonOrder;
use App\Mail\NewOrderMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrderController extends Controller
{
    public function index()
    {
        return Inertia::render('Checkout/Index');
    }

    /** Стоимость доставки до терминала ТК в Новосибирске, ₽ */
    public const DELIVERY_COST = 300;

    public function store(Request $request, InventoryService $inventory)
    {
        $validated = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_lastname' => 'required_if:delivery_type,delivery|nullable|string|max:255',
            'customer_middlename' => 'required_if:delivery_type,delivery|nullable|string|max:255',
            'customer_phone' => ['required', 'string', 'max:25', function ($attr, $value, $fail) {
                $digits = preg_replace('/\D/', '', (string) $value);
                if (strlen($digits) !== 11 || ! in_array($digits[0], ['7', '8'], true)) {
                    $fail('Введите телефон полностью, например: +7 (999) 000-00-00');
                }
            }],
            'customer_email' => 'nullable|email|max:255',
            'customer_comment' => 'nullable|string|max:2000',
            'delivery_type' => 'required|in:pickup,delivery',
            'delivery_company' => 'required_if:delivery_type,delivery|nullable|in:cdek,energia',
            'delivery_city' => 'required_if:delivery_type,delivery|nullable|string|max:255',
            'delivery_point' => 'required_if:delivery_company,cdek|nullable|string|max:500',
            'delivery_address' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:999',
        ], [
            'customer_lastname.required_if' => 'Укажите фамилию — требуется для отправки транспортной компанией.',
            'customer_middlename.required_if' => 'Укажите отчество — требуется для отправки транспортной компанией.',
            'delivery_company.required_if' => 'Выберите транспортную компанию.',
            'delivery_city.required_if' => 'Укажите город получения.',
            'delivery_point.required_if' => 'Выберите пункт выдачи СДЭК.',
        ]);

        $digits = preg_replace('/\D/', '', $validated['customer_phone']);
        if ($digits[0] === '8') {
            $digits = '7'.substr($digits, 1);
        }
        $phone = '+7 ('.substr($digits, 1, 3).') '.substr($digits, 4, 3)
            .'-'.substr($digits, 7, 2).'-'.substr($digits, 9, 2);

        $isDelivery = $validated['delivery_type'] === 'delivery';
        $deliveryCost = $isDelivery ? self::DELIVERY_COST : 0;
        $customerName = $isDelivery
            ? trim($validated['customer_lastname'].' '.$validated['customer_name'].' '.$validated['customer_middlename'])
            : $validated['customer_name'];

        try {
            $order = DB::transaction(function () use ($request, $inventory, $validated, $isDelivery, $deliveryCost, $customerName, $phone) {
                $reservedProducts = $inventory->reserve($validated['items']);

                $order = Order::create([
                    'user_id' => $request->user()?->id,
                    'number' => (string) Str::uuid(),
                    'customer_name' => $customerName,
                    'customer_lastname' => $isDelivery ? $validated['customer_lastname'] : null,
                    'customer_middlename' => $isDelivery ? $validated['customer_middlename'] : null,
                    'customer_phone' => $phone,
                    'customer_email' => $validated['customer_email'] ?? null,
                    'customer_comment' => $validated['customer_comment'] ?? null,
                    'delivery_type' => $validated['delivery_type'],
                    'delivery_company' => $isDelivery ? $validated['delivery_company'] : null,
                    'delivery_city' => $isDelivery ? $validated['delivery_city'] : null,
                    'delivery_point' => ($isDelivery && ($validated['delivery_company'] ?? null) === 'cdek')
                        ? ($validated['delivery_point'] ?? null)
                        : null,
                    'delivery_cost' => $deliveryCost,
                    'delivery_address' => $validated['delivery_address'] ?? null,
                    'status' => Order::STATUS_NEW,
                    'bazon_export_status' => config('services.bazon.orders.enabled')
                        ? Order::BAZON_EXPORT_PENDING
                        : Order::BAZON_EXPORT_DISABLED,
                    'total' => 0,
                ]);

                $total = 0;
                foreach ($reservedProducts as [$product, $quantity]) {
                    $subtotal = $product->price * $quantity;
                    $total += $subtotal;

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'bazon_id' => $product->bazon_id,
                        'name' => $product->name,
                        'price' => $product->price,
                        'quantity' => $quantity,
                        'subtotal' => $subtotal,
                    ]);
                }

                $order->update([
                    'number' => Order::generateNumber($order->id),
                    'total' => $total + $deliveryCost,
                ]);

                return $order;
            });
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('Ошибка создания заказа: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'error' => 'Не удалось создать заказ.',
            ], 500);
        }

        if ($order->bazon_export_status === Order::BAZON_EXPORT_PENDING) {
            try {
                ExportBazonOrder::dispatch($order->id);
            } catch (\Throwable $e) {
                $order->update([
                    'bazon_export_status' => Order::BAZON_EXPORT_NEEDS_REVIEW,
                    'bazon_export_error' => mb_substr($e->getMessage(), 0, 10000),
                ]);
                \Log::error('Не удалось поставить экспорт заказа в очередь: '.$e->getMessage());
            }
        }

        try {
            Mail::queue(new NewOrderMail($order->fresh('items')));
            $order->update(['email_sent' => true]);
        } catch (\Exception $e) {
            \Log::error('Не удалось поставить письмо в очередь: '.$e->getMessage());
        }

        $request->session()->put('last_order_id', $order->id);

        return response()->json([
            'success' => true,
            'order_number' => $order->number,
            'order_id' => $order->id,
        ]);
    }

    public function success(Request $request)
    {
        $orderId = (int) $request->query('order_id');

        // Защита от перебора чужих заказов (IDOR):
        // заказ виден только в сессии, где он был оформлен,
        // либо авторизованному владельцу заказа
        $ownsBySession = $orderId && (int) $request->session()->get('last_order_id') === $orderId;

        if (! $ownsBySession) {
            $order = Order::find($orderId);
            abort_unless(
                $order && $request->user() && $order->user_id === $request->user()->id,
                403
            );
        }

        $order = Order::with('items')->findOrFail($orderId);

        return Inertia::render('Checkout/Success', [
            'order' => $order,
        ]);
    }

    /**
     * История заказов авторизованного пользователя (личный кабинет).
     */
    public function history(Request $request)
    {
        $orders = $request->user()
            ->orders()
            ->with('items')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
        ]);
    }
}
