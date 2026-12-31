<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\SQSService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    protected SQSService $sqs;

    public function __construct(SQSService $sqs)
    {
        $this->sqs = $sqs;
    }

    /**
     * Store a new booking
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'tenant_id' => 'required|integer|exists:tenants,id',
                'service_id' => 'required|integer|exists:services,id',
                'customer_name' => 'required|string|max:255',
                'customer_phone' => 'required|string|max:20',
                'booking_datetime' => 'required|date|after:now',
                'duration_minutes' => 'required|integer|min:15|max:480',
                'notes' => 'nullable|string|max:1000',
                'staff_id' => 'nullable|integer|exists:users,id',
                'price' => 'required|numeric|min:0',
                'payment_method' => 'nullable|string|in:cash,card,qr,transfer',
            ]);

            $booking = Booking::create([
                'tenant_id' => $validated['tenant_id'],
                'service_id' => $validated['service_id'],
                'customer_id' => auth()->id(),
                'customer_name' => $validated['customer_name'],
                'customer_phone' => $validated['customer_phone'],
                'booking_datetime' => $validated['booking_datetime'],
                'duration_minutes' => $validated['duration_minutes'],
                'notes' => $validated['notes'] ?? null,
                'staff_id' => $validated['staff_id'] ?? null,
                'price' => $validated['price'],
                'payment_method' => $validated['payment_method'] ?? 'cash',
                'status' => 'pending',
            ]);

            // Send to SQS for inventory processing
            try {
                $this->sqs->sendBookingEvent([
                    'booking_id' => $booking->id,
                    'tenant_id' => $booking->tenant_id,
                    'customer_name' => $booking->customer_name,
                    'customer_phone' => $booking->customer_phone,
                    'booking_datetime' => $booking->booking_datetime->toIso8601String(),
                    'duration_minutes' => $booking->duration_minutes,
                    'price' => $booking->price,
                    'status' => $booking->status,
                    'created_at' => now()->toIso8601String(),
                ]);
            } catch (\Exception $e) {
                Log::warning('SQS send failed (non-critical)', [
                    'error' => $e->getMessage(),
                    'booking_id' => $booking->id,
                ]);
            }

            Log::info('Booking created', [
                'booking_id' => $booking->id,
                'tenant_id' => $booking->tenant_id,
                'status' => $booking->status,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Booking created successfully',
                'data' => [
                    'booking_id' => $booking->id,
                    'status' => $booking->status,
                    'estimated_processing_time' => '30 seconds',
                ],
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Booking creation failed', [
                'error' => $e->getMessage(),
                'input' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create booking',
            ], 500);
        }
    }

    /**
     * Display the specified booking
     */
    public function show(string $id): JsonResponse
    {
        try {
            $booking = Booking::with(['service', 'staff', 'tenant'])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $booking,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Booking not found',
            ], 404);
        }
    }

    /**
     * List all bookings (with filters)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Booking::with(['service', 'staff']);

            if ($request->has('tenant_id')) {
                $query->where('tenant_id', $request->tenant_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('from_date')) {
                $query->where('booking_datetime', '>=', $request->from_date);
            }

            if ($request->has('to_date')) {
                $query->where('booking_datetime', '<=', $request->to_date);
            }

            $bookings = $query->orderBy('booking_datetime', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $bookings->items(),
                'pagination' => [
                    'current_page' => $bookings->currentPage(),
                    'last_page' => $bookings->lastPage(),
                    'per_page' => $bookings->perPage(),
                    'total' => $bookings->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to list bookings', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve bookings',
            ], 500);
        }
    }

    /**
     * Get bookings for a specific user
     */
    public function userBookings(string $userId): JsonResponse
    {
        try {
            $bookings = Booking::with('service')
                ->where(function ($q) use ($userId) {
                    $q->where('customer_id', $userId)
                      ->orWhere('tenant_id', $userId);
                })
                ->orderBy('booking_datetime', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $bookings,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve user bookings',
            ], 500);
        }
    }

    /**
     * Update the specified booking
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $booking = Booking::findOrFail($id);

            $validated = $request->validate([
                'status' => 'nullable|in:pending,confirmed,completed,cancelled,unavailable',
                'staff_id' => 'nullable|integer|exists:users,id',
                'notes' => 'nullable|string|max:1000',
                'price' => 'nullable|numeric|min:0',
                'payment_method' => 'nullable|string|in:cash,card,qr,transfer',
            ]);

            $booking->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Booking updated',
                'data' => $booking,
            ]);
        } catch (\Exception $e) {
            Log::error('Booking update failed', [
                'error' => $e->getMessage(),
                'booking_id' => $id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update booking',
            ], 500);
        }
    }

    /**
     * Cancel the specified booking
     */
    public function cancel(string $id): JsonResponse
    {
        try {
            $booking = Booking::findOrFail($id);

            if (!in_array($booking->status, ['pending', 'confirmed'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot cancel booking with status: ' . $booking->status,
                ], 400);
            }

            $booking->update(['status' => 'cancelled']);

            return response()->json([
                'success' => true,
                'message' => 'Booking cancelled',
                'data' => $booking,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel booking',
            ], 500);
        }
    }

    /**
     * Remove the specified booking
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $booking = Booking::findOrFail($id);

            if ($booking->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Can only delete pending bookings',
                ], 400);
            }

            $booking->delete();

            return response()->json([
                'success' => true,
                'message' => 'Booking deleted',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete booking',
            ], 500);
        }
    }
}
