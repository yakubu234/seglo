@extends('backend.backend_layout')
@section('page-title', isset($payment_method) ? __('Update') . ' ' . __('Payment_Method') : __('Add') . ' ' . __('Payment_Method'))
@push('page-css')
@endpush
@section('page-content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-6 row-gap-4">
        <div class="d-flex flex-column justify-content-center">
            <h4 class="mb-0">{{ isset($payment_method) ? __('Update') . ' ' . __('Payment_Method') : __('Add') . ' ' . __('Payment_Method') }}</h4>
        </div>
        @include('backend.components.breadcrumb', [
            'breadcrumbs' => [
                [
                    'label' => '<i class="ti tabler-home"></i>',
                    'link' => '#'
                ],
                [
                    'label' => __('Account'),
                    'link' => '#'
                ],
                [
                    'label' => isset($payment_method) ? __('Update') . ' ' . __('Payment_Method') : __('Add') . ' ' . __('Payment_Method'),
                    'active' => true
                ]
            ]
        ])
    </div>

    @if(session('success'))
        {!! insertSuccess(session('success')) !!}
    @endif
    @if(session('error'))
        {!! insertFailed(session('error')) !!}
    @endif


    <div class="row">
        <div class="col-12">
            <form action="{{ isset($payment_method) ? route('payment-method.update', encrypt($payment_method->id)) : route('payment-method.store') }}" method="POST">
                @csrf
                @if(isset($payment_method))
                    @method('PUT')
                @endif
                <div class="card">
                    <div class="card-body">
                        @php
                            $selectedAccountType = old('account_type', isset($payment_method) ? $payment_method->account_type : '');
                            $selectedStatus = old('status', isset($payment_method) ? $payment_method->status : '');
                        @endphp
                        <div class="row">
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="mb-5">
                                    <label class="form-label" for="account_type">{{ __('Account_Type') }} {!! requiredField() !!}</label>
                                    <select class="form-select select2 @error('account_type') is-invalid @enderror" 
                                        name="account_type" id="account_type" data-placeholder="{{ __('Select') }} {{ __('Account_Type') }}">
                                        <option value="">{{ __('Select') }} {{ __('Account_Type') }}</option>
                                        <option value="Cash" {{ $selectedAccountType == 'Cash' ? 'selected' : '' }}>
                                            {{ __('Cash') }}
                                        </option>
                                        <option value="Cash on Delivery" {{ $selectedAccountType == 'Cash on Delivery' ? 'selected' : '' }}>
                                            {{ __('Cash on Delivery') }}
                                        </option>
                                        <option value="Bank_Account" {{ $selectedAccountType == 'Bank_Account' ? 'selected' : '' }}>
                                            {{ __('Bank_Account') }}
                                        </option>
                                        <option value="Card" {{ $selectedAccountType == 'Card' ? 'selected' : '' }}>
                                            {{ __('Card') }}
                                        </option>
                                        <option value="Mobile_Banking" {{ $selectedAccountType == 'Mobile_Banking' ? 'selected' : '' }}>
                                            {{ __('Mobile_Banking') }}
                                        </option>
                                    </select>
                                    @error('account_type')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="clear-fix"></div>
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="mb-5">
                                    <label class="form-label" for="name">{{ __('Account') }} {{ __('Name') }} {!! requiredField() !!}</label>
                                    <input type="text" class="form-control @error('name') is-invalid @enderror" 
                                        placeholder="{{ __('Account') }} {{ __('Name') }}" name="name" id="name" 
                                        value="{{ old('name', isset($payment_method) ? $payment_method->name : '') }}" />
                                    @error('name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="mb-5">
                                    <label class="form-label" for="description">{{ __('Description') }}</label>
                                    <textarea type="text" class="form-control @error('description') is-invalid @enderror" 
                                        placeholder="{{ __('Description') }}" name="description" id="description" 
                                        >{{ old('description', isset($payment_method) ? $payment_method->description : '') }}</textarea>
                                    @error('description')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="mb-5">
                                    <label class="form-label" for="current_balance">{{ __('opening_balance') }} {!! requiredField() !!}</label>
                                    <input type="text" class="form-control number-input @error('current_balance') is-invalid @enderror" 
                                        placeholder="{{ __('opening_balance') }}" name="current_balance" id="current_balance" 
                                        value="{{ old('current_balance', isset($payment_method) ? $payment_method->current_balance : '') }}" />
                                    @error('current_balance')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="mb-5">
                                    <label class="form-label" for="status">{{ __('Status') }} {!! requiredField() !!}</label>
                                    <select class="form-select select2 @error('status') is-invalid @enderror" 
                                        name="status" id="status" data-placeholder="{{ __('Select') }} {{ __('Status') }}">
                                        <option value="">{{ __('Select') }} {{ __('Status') }}</option>
                                            <option value="Enable" {{ $selectedStatus == 'Enable' ? 'selected' : '' }}>
                                            {{ __('Enable') }}
                                            </option>
                                            <option value="Disable" {{ $selectedStatus == 'Disable' ? 'selected' : '' }}>
                                            {{ __('Disable') }}
                                            </option>
                                    </select>
                                    @error('status')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-lg-4">
                                <div class="mb-5">
                                    @php $selectedOnline = old('enable_in_online', isset($payment_method) ? ($payment_method->enable_in_online ?? 'No') : 'No'); @endphp
                                    <label class="form-label" for="enable_in_online">{{ __('Enable in Online') }} {!! requiredField() !!}</label>
                                    <select class="form-select select2 @error('enable_in_online') is-invalid @enderror"
                                        name="enable_in_online" id="enable_in_online" data-placeholder="{{ __('Select') }}">
                                        <option value="">{{ __('Select') }}</option>
                                        <option value="Yes" {{ $selectedOnline == 'Yes' ? 'selected' : '' }}>{{ __('Yes') }}</option>
                                        <option value="No" {{ $selectedOnline == 'No' ? 'selected' : '' }}>{{ __('No') }}</option>
                                    </select>
                                    <small class="text-muted">{{ __('If Yes, this payment method will show on ecommerce checkout.') }}</small>
                                    @error('enable_in_online')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <div class="d-flex">
                            <button type="submit" class="btn btn-primary waves-effect waves-light me-4">
                                {!! submitIconWithText(isset($payment_method) ? $payment_method : '') !!}
                            </button>
                            <a href="{{ route('payment-method.index') }}" class="btn btn-primary waves-effect waves-light">
                                {!! backIconWithText() !!}
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
@push('page-js')
<script>
$(function () {
    "use strict";

    // Sync Select2 on page load (edit mode, validation redirect)
    $('#account_type').trigger('change');
    $('#status').trigger('change');
});
</script>
@endpush

