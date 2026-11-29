<?php

namespace App\Http\Requests\Storefront;

use App\Models\ProductReview;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $review = $this->route('productReview');

        return $user !== null
            && $review instanceof ProductReview
            && $review->user_id === $user->id;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'summary' => is_string($this->input('summary')) ? trim($this->input('summary')) : $this->input('summary'),
            'body' => is_string($this->input('body')) ? trim($this->input('body')) : $this->input('body'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'summary' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:1500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.min' => 'Rating minimal 1 bintang.',
            'rating.max' => 'Rating maksimal 5 bintang.',
            'summary.min' => 'Judul singkat minimal 3 karakter.',
            'body.min' => 'Isi ulasan minimal 10 karakter.',
        ];
    }
}
