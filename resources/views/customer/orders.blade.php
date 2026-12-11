
@extends('layouts.customer')

@section('title', 'FruitStore - Lịch sử đơn hàng')

@section('content')

<div class="orders-page">

    {{-- TIÊU ĐỀ --}}
    <div class="orders-header">
        <div>
            <span class="section-label">MY ACCOUNT</span>
            <h1>Lịch sử đơn hàng</h1>
            <p>Theo dõi và quản lý những đơn hàng của bạn.</p>
        </div>

        <a href="{{ route('customer.store') }}" class="orders-back">
            <i class="bi bi-arrow-left"></i>
            Tiếp tục mua sắm
        </a>
    </div>

    {{-- THÔNG BÁO --}}
    <div id="ordersMessage" class="orders-message" hidden></div>

    {{-- THỐNG KÊ --}}
    <div class="orders-stats">

        <div class="orders-stat-card">
            <span class="orders-stat-icon">
                <i class="bi bi-receipt"></i>
            </span>

            <div>
                <strong id="totalOrders">0</strong>
                <small>Tổng đơn hàng</small>
            </div>
        </div>

        <div class="orders-stat-card">
            <span class="orders-stat-icon pending">
                <i class="bi bi-clock-history"></i>
            </span>

            <div>
                <strong id="processingOrders">0</strong>
                <small>Đang xử lý</small>
            </div>
        </div>

        <div class="orders-stat-card">
            <span class="orders-stat-icon completed">
                <i class="bi bi-check-circle"></i>
            </span>

            <div>
                <strong id="completedOrders">0</strong>
                <small>Đã hoàn thành</small>
            </div>
        </div>

    </div>

    {{-- DANH SÁCH ĐƠN HÀNG --}}
    <section class="orders-panel">

        <div class="orders-panel-heading">
            <div>
                <h2>Đơn hàng của tôi</h2>
                <p>Thông tin các đơn hàng bạn đã đặt.</p>
            </div>

            <span class="orders-total" id="ordersTotal">
                0 đơn hàng
            </span>
        </div>

        <div class="table-responsive">

            <table class="table orders-table">

                <thead>
                    <tr>
                        <th>Đơn hàng</th>
                        <th>Ngày đặt</th>
                        <th>Sản phẩm</th>
                        <th>Tổng tiền</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>

                <tbody id="ordersTableBody">

                    <tr>
                        <td colspan="5" class="orders-empty">
                            <div class="orders-empty-content">
                                <div class="orders-empty-icon">
                                    <i class="bi bi-arrow-repeat"></i>
                                </div>

                                <h3>Đang tải đơn hàng...</h3>
                                <p>Vui lòng chờ trong giây lát.</p>
                            </div>
                        </td>
                    </tr>

                </tbody>

            </table>

        </div>

    </section>

</div>

@endsection

@push('scripts')
<script src="{{ asset('js/config.js') }}"></script>
<script src="{{ asset('js/customer-orders.js') }}"></script>
@endpush
