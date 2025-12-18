<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'title' => 'required|string',
                'status' => 'sometimes|in:todo,done',
                'description' => 'nullable|string',
                'deadline_date' => 'required|date_format:d/m/Y',
                'priority' => 'required|in:low,medium,high',
            ]);

            $task = $request->user()->tasks()->create([
                'title' => $request->user()->name . ' - ' . $validated['title'],
                'description' => $validated['description'] ?? null,
                'deadline_date' => Carbon::createFromFormat('d/m/Y', $validated['deadline_date']),
                'priority' => $validated['priority'],
                'is_completed' => ($validated['status'] ?? 'todo') === 'done',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Task created successfully',
                'data' => $this->formatTask($task),
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    public function index(Request $request)
    {
        try {
            $query = $request->user()->tasks();

            if ($request->filled('status')) {
                if ($request->status === 'done') {
                    $query->where('is_completed', 1);
                } elseif ($request->status === 'todo') {
                    $query->where('is_completed', 0);
                }
            }

            if ($request->filled('priority')) {
                $query->where('priority', $request->priority);
            }

            if ($request->filled('deadline_from')) {
                $query->whereDate('deadline_date', '>=', $request->deadline_from);
            }

            if ($request->filled('deadline_to')) {
                $query->whereDate('deadline_date', '<=', $request->deadline_to);
            }

            if ($request->filled('sort')) {
                $order = $request->get('order', 'asc');

                $order = in_array($order, ['asc', 'desc']) ? $order : 'asc';

                if ($request->sort === 'deadline') {
                    $query->orderBy('deadline_date', $order);
                }
            } else {
                $query->latest();
            }

            $tasks = $query->get()->map(
                fn($task) => $this->formatTask($task)
            );

            return response()->json([
                'success' => true,
                'message' => 'Tasks retrieved successfully',
                'data' => $tasks,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve tasks',
            ], 500);
        }
    }

    public function complete(Request $request, $id)
    {
        try {
            $task = $request->user()->tasks()->findOrFail($id);

            // if ($task->is_completed === 1) {
            //     $task->update([
            //         'is_completed' => 0,
            //     ]);
            // } else {
            //     $task->update([
            //         'is_completed' => 1,
            //     ]);
            // }
            $task->update([
                'is_completed' => ! $task->is_completed,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Task marked as completed',
            ], 200);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Task not found',
            ], 404);
        }
    }

    public function reminder(Request $request)
    {
        try {
            $now = Carbon::now('Asia/Jakarta');
            $tomorrow = $now->copy()->addDay();

            $tasks = $request->user()->tasks()
                ->where('is_completed', 0)
                ->whereBetween('deadline_date', [
                    $now,
                    $tomorrow
                ])
                ->get()
                ->map(fn($task) => $this->formatTask($task));

            return response()->json([
                'success' => true,
                'message' => 'Reminder tasks retrieved successfully',
                'data' => $tasks,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve reminder tasks',
            ], 500);
        }
    }

    public function destroy(Request $request, $id)
    {
        try {
            $task = $request->user()->tasks()->findOrFail($id);

            $task->delete();

            return response()->json([
                'success' => true,
                'message' => 'Task deleted successfully',
            ], 200);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Task not found',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete task',
            ], 500);
        }
    }

    private function formatTask($task)
    {
        $needsAttention =
            str_contains(strtolower($task->title), 'urgent') ||
            str_contains(strtolower($task->title), 'client') ||
            str_contains(strtolower($task->priority), 'high');
            
        return [
            'id' => $task->id,
            'title' => $task->title,
            'description' => $task->description,
            'deadline_date' => $task->deadline_date,
            'priority' => $task->priority,
            'is_completed' => $task->is_completed,
            'needs_attention' => $needsAttention,
        ];
    }
}
