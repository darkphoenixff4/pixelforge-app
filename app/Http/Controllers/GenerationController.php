<?php

namespace App\Http\Controllers;

use App\Actions\CreateGeneration;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Enums\ToastType;
use App\Exceptions\InsufficientCredits;
use App\Exceptions\PixelforgeException;
use App\Http\Requests\GenerationStoreRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()->latest()->paginate()->toResourceCollection();

        return Inertia::render('generations/Index', [
            'generations' => $generations,
        ]);
    }

    public function create(Request $request): Response
    {
        $creditAccount = $request->user()->creditAccount()->firstOrNew([], [
            'balance' => money(0), 'held' => money(0),
        ]);

        return Inertia::render('generations/Create', [
            'credits' => $creditAccount->toResource(),
            'sizes' => ImageSize::createDropdown(),
            'qualities' => ImageQuality::createDropdown(),
            'defaults' => [
                'size' => ImageSize::Square->value,
                'quality' => ImageQuality::Medium->value,
            ],
        ]);
    }

    public function store(GenerationStoreRequest $request, CreateGeneration $createGeneration): RedirectResponse
    {
        $prompt = $request->validated('prompt');
        $size = $request->enum('size', ImageSize::class);
        $quality = $request->enum('quality', ImageQuality::class);
        $referenceImages = $request->validated('reference_images') ?? [];

        try {
            $generation = $createGeneration->handle($request->user(), $prompt, $size, $quality, $referenceImages);
        } catch (InsufficientCredits $e) {
            $this->toast($e->getMessage(), ToastType::Error);

            return back()->withErrors(['credits' => $e->getMessage()]);
        } catch (PixelforgeException $e) {
            report($e);

            $this->toast($e->getUserFacingMessage(), ToastType::Error);

            return back()->withErrors(['pricing' => $e->getUserFacingMessage()]);
        } catch (ConnectionException $e) {
            report($e);
            $this->toast('Unable to connect to Pixelforge momentarily.', ToastType::Error);

            return back()->withErrors(['pricing' => 'Unable to connect to Pixelforge momentarily.']);
        }

        $this->toast('Submitted prompt for your image.');

        return to_route('generations.index');
    }
}
