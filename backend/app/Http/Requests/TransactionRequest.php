<?php

namespace App\Http\Requests;

use App\Models\Transaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $allowedCategories = Transaction::CATEGORIES[(string) $this->input('type')] ?? [];

        return [
            'type' => ['required', 'in:income,expense'],
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'category' => ['required', 'string', 'max:60', Rule::in($allowedCategories)],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Jenis transaksi wajib dipilih.',
            'type.in' => 'Jenis transaksi harus berupa pemasukan atau pengeluaran.',
            'title.required' => 'Judul transaksi wajib diisi.',
            'title.max' => 'Judul transaksi maksimal 200 karakter.',
            'amount.required' => 'Nominal wajib diisi.',
            'amount.integer' => 'Nominal harus berupa angka bulat tanpa titik atau koma.',
            'amount.min' => 'Nominal minimal 1 rupiah.',
            'amount.max' => 'Nominal terlalu besar.',
            'category.required' => 'Kategori wajib dipilih.',
            'category.max' => 'Kategori maksimal 60 karakter.',
            'category.in' => 'Kategori tidak sesuai dengan jenis transaksi.',
            'transaction_date.required' => 'Tanggal transaksi wajib diisi.',
            'transaction_date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'notes.max' => 'Catatan tambahan maksimal 2000 karakter.',
        ];
    }
}
