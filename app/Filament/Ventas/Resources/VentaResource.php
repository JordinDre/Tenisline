<?php

namespace App\Filament\Ventas\Resources;

use App\Models\User;
use Filament\Tables;
use App\Models\Venta;
use App\Models\Escala;
use App\Models\Direccion;
use Filament\Forms\Get;
use App\Models\Producto;
use App\Models\TipoPago;
use App\Models\ValeRegalo;
use Filament\Forms\Form;
use Filament\Tables\Table;
use App\Services\GuatexService;
use App\Services\TwilioSmsService;
use App\Enums\EstadoVentaStatus;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManagerStatic as InterventionImage;
use Filament\Forms\Components\Grid;
use Filament\Tables\Actions\Action;
use Illuminate\Contracts\View\View;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\Auth;
use Filament\Forms\Components\Hidden;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\Section as InfolistSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\Actions as InfolistActions;
use Filament\Infolists\Components\Actions\Action as InfolistAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Forms\Components\Placeholder;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Enums\FiltersLayout;
use App\Http\Controllers\VentaController;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\ViewField;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Controllers\GUATEXController;
use Filament\Tables\Enums\ActionsPosition;
use App\Http\Controllers\ProductoController;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use App\Filament\Ventas\Resources\VentaResource\Pages;
use BezhanSalleh\FilamentShield\Contracts\HasShieldPermissions;

class VentaResource extends Resource implements HasShieldPermissions
{
    protected static ?string $model = Venta::class;

    protected static ?string $modelLabel = 'Venta';

    protected static ?string $pluralModelLabel = 'Ventas';

    protected static ?string $navigationIcon = 'heroicon-s-shopping-bag';

    protected static ?string $navigationLabel = 'Ventas';

    protected static ?string $navigationGroup = 'Ventas';

    protected static ?int $navigationSort = 1;

    public static function getPermissionPrefixes(): array
    {
        return [
            'view_any',
            'view',
            'create',
            /* 'update', */
            'liquidate',
            /* 'factura', */
            'annular',
            'return',
            /* 'facturar',
            'credit_note', */
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('bodega_id')
                    ->relationship(
                        'bodega',
                        'bodega',
                        fn (Builder $query) => $query->whereHas('user', function ($query) {
                            $query->where('user_id', Auth::user()->id);
                        })
                    )
                    ->preload()
                    ->default(1)
                    ->columnSpanFull()
                    ->searchable()
                    ->required(),
                Wizard::make([
                    /* Wizard\Step::make('Cliente')
                        ->schema([
                            Select::make('cliente_id')
                                ->label('Cliente')
                                ->relationship('cliente', 'name', fn (Builder $query) => $query->role(['cliente', 'colaborador']))
                                ->optionsLimit(20)
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (Set $set) {
                                    $set('tipo_pago_id', null);
                                })
                                ->searchable(),
                            Textarea::make('observaciones')
                                ->columnSpanFull(),
                        ]), */
                    Wizard\Step::make('Productos')
                        ->schema([
                            Repeater::make('detalles')
                                ->label('')
                                ->relationship()
                                ->defaultItems(1)
                                ->minItems(1)
                                ->columns(['default' => 4, 'md' => 6, 'lg' => 1, 'xl' => 6])
                                ->grid([
                                    'default' => 1,
                                    'md' => 2,
                                    'xl' => 3,
                                ])
                                ->schema([
                                    Select::make('producto_id')
                                        ->label('Producto')
                                        ->relationship('producto', 'descripcion')
                                        ->getOptionLabelFromRecordUsing(fn (Producto $record, Get $get) => ProductoController::renderProductos($record, 'venta', $get('../../bodega_id'), $get('../../cliente_id')))
                                        ->allowHtml()
                                        ->searchable(['id', 'codigo', 'descripcion', 'marca.marca', 'genero', 'talla'])
                                        ->getSearchResultsUsing(function (string $search, Get $get): array {
                                            return ProductoController::searchProductos($search, 'venta', $get('../../bodega_id'), $get('../../cliente_id'));
                                        })
                                        ->optionsLimit(10)
                                        ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                        ->columnSpan(['default' => 4, 'md' => 6, 'lg' => 1, 'xl' => 6])
                                        ->required(),
                                    TextInput::make('cantidad')
                                        ->label('Cantidad')
                                        ->default(1)
                                        ->minValue(1)
                                        ->inputMode('decimal')
                                        ->rule('numeric')
                                        ->columnSpan(['default' => 2, 'md' => 3, 'lg' => 4, 'xl' => 2])
                                        ->required(),
                                    TextInput::make('precio')
                                        ->label('Precio')
                                        /* ->live(onBlur: true) */
                                        /* ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                            if ($state) {
                                                $userRoles = Auth::user()->roles->pluck('name');
                                                $role = collect(User::VENTA_ROLES)->first(fn ($r) => $userRoles->contains($r));
                                                $escala = Escala::where('precio', '<', $state)
                                                    ->where('producto_id', $get('producto_id'))
                                                    ->whereHas('role', fn ($q) => $q->where('name', $role))
                                                    ->orderByDesc('precio')
                                                    ->first();
                                                if ($escala) {
                                                    $set('escala_id', $escala->id);
                                                    $set('comision', $escala->comision);
                                                    $set('subtotal', round((float) $state * (float) $get('cantidad'), 2));
                                                    $set('ganancia', round((float) $state * (float) $get('cantidad') * ($escala->comision / 100), 2));

                                                    return;
                                                }
                                            }
                                        }) */
                                        ->default(0)
                                        ->readOnly()
                                        ->required()
                                        ->prefix('Q')
                                        ->inputMode('decimal')
                                        ->rule('numeric')
                                        /* ->minValue(function (Get $get) {
                                            $userRoles = Auth::user()->roles->pluck('name');
                                            $role = collect(User::ORDEN_ROLES)->first(fn ($r) => $userRoles->contains($r));

                                            return Escala::where('producto_id', $get('producto_id'))
                                                ->whereHas('role', fn ($q) => $q->where('name', $role))
                                                ->orderBy('precio')
                                                ->first()->precio;
                                        }) */
                                        ->columnSpan(['default' => 2, 'md' => 3, 'lg' => 4, 'xl' => 2]),
                                    TextInput::make('subtotal')
                                        ->label('SubTotal')
                                        ->prefix('Q')
                                        ->default(0)
                                        ->readOnly()
                                        ->columnSpan(['default' => 2,  'md' => 3, 'lg' => 4, 'xl' => 2]),
                                ])->collapsible()->columnSpanFull()->reorderableWithButtons()->reorderable()->addActionLabel('Agregar Producto'),

                        ]),
                    Wizard\Step::make('Cliente y Pagos')
                        ->schema([
                            Grid::make([
                                'default' => 1,
                                'md' => 10,
                            ])
                                ->schema([
                                    /* Select::make('tipo_pago_id')
                                        ->label('Tipo de Pago')
                                        ->required()
                                        ->columnSpan(['sm' => 1, 'md' => 8])
                                        ->options(
                                            fn(Get $get) => User::find($get('cliente_id'))?->tipo_pagos->pluck('tipo_pago', 'id') ?? []
                                        )
                                        ->live()
                                        ->afterStateUpdated(function (Set $set, Get $get) {
                                            $set('pagos', []);
                                        })
                                        ->searchable()
                                        ->rules([
                                            fn(Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                                if ($get('total') < collect($get('pagos'))->sum('monto') && $value == 4) {
                                                    $fail('El monto total de los pagos no puede ser mayor al total de la orden.');
                                                }
                                            },
                                        ])
                                        ->preload(), */
                                    Select::make('cliente_id')
                                         ->label('Cliente')
                                         ->relationship('cliente', 'name', fn (Builder $query) => $query->role(['cliente', 'colaborador']))
                                         ->getOptionLabelFromRecordUsing(
                                             fn ($record) => "{$record->id} - {$record->nit} - {$record->razon_social} - {$record->name}" . ($record->apellido ? " {$record->apellido}" : "")
                                         )
                                         ->searchable([
                                             'id',
                                             'nit',
                                             'name',
                                             'apellido',
                                             'razon_social',
                                             'telefono'
                                         ])
                                         ->optionsLimit(20)
                                         ->required()
                                         ->columnSpan(['sm' => 1, 'md' => 9]),
                                    /* Toggle::make('facturar_cf')
                                        ->inline(false)
                                        ->live()
                                        ->disabled(fn(Get $get) => $get('total') >= Factura::CF)
                                        ->afterStateUpdated(function (Set $set, Get $get) {
                                            if (! $get('facturar_cf')) {
                                                $set('comp', false);
                                            }
                                        })
                                        ->label('Facturar CF'),
                                       Toggle::make('comp')
                                        ->inline(false)
                                        ->label('Comp')
                                        ->disabled(fn (Get $get) => $get('facturar_cf') == false || $get('total') >= Factura::CF), */
                                ]),
                            Repeater::make('pagos')
                                ->label('Pagos')
                                ->required()
                                ->relationship()
                                ->minItems(1)
                                ->defaultItems(1)
                                ->columns(7)
                                ->schema([
                                     Select::make('tipo_pago_id')
                                         ->label('Forma de Pago')
                                         ->relationship('tipo_pago', 'tipo_pago', fn (Builder $query) => $query->whereIn('tipo_pago', TipoPago::FORMAS_PAGO_VENTA))
                                         ->required()
                                         ->live()
                                         ->columnSpan(['sm' => 1, 'md' => 1])
                                         ->searchable()
                                         ->preload()
                                         ->afterStateUpdated(function (\Filament\Forms\Set $set, $state) {
                                             $tipo = optional(TipoPago::find($state))->tipo_pago;
                                             if ($tipo !== 'VALE DE REGALO') {
                                                 $set('vale_regalo_id', null);
                                             }
                                         }),
                                     Select::make('vale_regalo_id')
                                         ->label('Vale de Regalo')
                                         ->columnSpan(['sm' => 1, 'md' => 2])
                                         ->visible(fn (Get $get) => optional(TipoPago::find($get('tipo_pago_id')))->tipo_pago === 'VALE DE REGALO')
                                         ->required(fn (Get $get) => optional(TipoPago::find($get('tipo_pago_id')))->tipo_pago === 'VALE DE REGALO')
                                         ->options(function ($record) {
                                             return ValeRegalo::where('estado', 'disponible')
                                                 ->when($record?->vale_regalo_id, fn ($q) => $q->orWhere('id', $record->vale_regalo_id))
                                                 ->get()
                                                 ->mapWithKeys(fn ($vale) => [
                                                     $vale->id => "No. {$vale->correlativo} - Q{$vale->monto} (De: {$vale->de} / Para: {$vale->para})"
                                                 ]);
                                         })
                                         ->searchable()
                                         ->preload()
                                         ->live()
                                         ->afterStateUpdated(function (\Filament\Forms\Set $set, $state) {
                                             if ($state) {
                                                 $vale = ValeRegalo::find($state);
                                                 if ($vale) {
                                                     $set('monto', $vale->monto);
                                                     $set('no_documento', $vale->correlativo);
                                                 }
                                             }
                                         }),
                                    TextInput::make('monto')
                                        ->label('Monto')
                                        ->prefix('Q')
                                        ->inputMode('decimal')
                                        ->rule('numeric')
                                        ->minValue(1)
                                        ->required(),
                                    TextInput::make('no_documento')
                                        ->label('No. Documento o Autorización')
                                        ->required(fn (Get $get) => ! in_array(optional(TipoPago::find($get('tipo_pago_id')))->tipo_pago, ['CONTADO', 'PAGO CONTRA ENTREGA', 'VALE DE REGALO'])),
                                    Select::make('banco_id')
                                        ->label('Banco')
                                        ->columnSpan(['sm' => 1, 'md' => 2])
                                        ->required(fn (Get $get) => ! in_array(optional(TipoPago::find($get('tipo_pago_id')))->tipo_pago, ['CONTADO', 'PAGO CONTRA ENTREGA', 'VALE DE REGALO']))
                                        ->relationship('banco', 'banco', function ($query) {
                                            return $query->whereIn('banco', Banco::BANCOS_DISPONIBLES);
                                        })
                                        ->searchable()
                                        ->preload(),
                                    DatePicker::make('fecha_transaccion')
                                        ->default(now())
                                        ->required(),
                                    FileUpload::make('imagen')
                                        ->required()
                                        ->image()
                                        // 'android/allowCamera' hace que Chrome en Android 14+ muestre la opción de cámara.
                                        ->acceptedFileTypes(['image/*', 'android/allowCamera'])
                                        ->downloadable()
                                        ->label('Imágen')
                                        ->imageEditor()
                                        ->disk(config('filesystems.disks.s3.driver'))
                                        ->directory(config('filesystems.upload_directory'))
                                        ->visibility('public')
                                        ->appendFiles()
                                        ->maxSize(5000)
                                        ->resize(50)
                                        ->openable()
                                        ->columnSpan(['sm' => 1, 'md' => 3])
                                        ->optimize('webp'),
                                ])
                                ->collapsible()->columnSpanFull()->reorderableWithButtons()->reorderable()->addActionLabel('Agregar Pago'),
                            Textarea::make('observaciones')
                                ->columnSpanFull(),
                        ]),
                ])->skippable()->columnSpanFull(),
                Grid::make(['default' => 2])
                    ->schema([
                        TextInput::make('subtotal')
                            ->prefix('Q')
                            ->readOnly()
                            ->label('SubTotal'),
                        TextInput::make('total')
                            ->readOnly()
                            ->prefix('Q')
                            /* ->rules([
                                fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                                    $user = User::find($get('cliente_id'));
                                    if ($get('tipo_pago_id') == 2 && $value > ($user->credito - $user->saldo)) {
                                        $fail('El Cliente no cuenta con suficiente crédito para realizar la compra.');
                                    }
                                    if ($user && in_array($user->nit, [null, '', 'CF', 'cf', 'cF', 'Cf'], true) && $value >= \App\Models\Factura::CF) {
                                        $fail('El Cliente no cuenta con NIT registrado para el valor de la Orden.');
                                    }
                                },
                            ]) */
                            ->label('Total'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Orden por defecto aquí (no en getEloquentQuery) para que el orden por columna funcione
            ->defaultSort('created_at', 'desc')
            ->extremePaginationLinks()
            ->paginated([10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('bodega.bodega')
                    ->numeric()
                    ->searchable()
                    ->copyable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('cliente.name')
                    ->label('Cliente')
                    ->formatStateUsing(fn ($record) => $record->cliente ? "{$record->cliente->name} {$record->cliente->apellido}" : '')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('cliente', function (Builder $q) use ($search) {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhere('apellido', 'like', "%{$search}%");
                        });
                    })
                    ->copyable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('asesor.name')
                    ->label('Vendedor')
                    ->formatStateUsing(fn ($record) => $record->asesor ? "{$record->asesor->name} {$record->asesor->apellido}" : '')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('asesor', function (Builder $q) use ($search) {
                            $q->where('name', 'like', "%{$search}%")
                                ->orWhere('apellido', 'like', "%{$search}%");
                        });
                    })
                    ->copyable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('estado')->badge(),
                Tables\Columns\TextColumn::make('motivo_pendiente')
                    ->label('Motivo pendiente')
                    ->state(fn ($record) => $record->estado === EstadoVentaStatus::ValidacionPago
                        ? implode(' / ', $record->motivosPendientes())
                        : null)
                    ->color('warning')
                    ->wrap(),
                Tables\Columns\TextColumn::make('tracking')
                    ->label('Tracking')
                    ->searchable()
                    ->copyable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
                Tables\Columns\TextColumn::make('paquetes')
                    ->label('Paquetes')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
                Tables\Columns\TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->numeric()
                    ->copyable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('total')
                    ->numeric()
                    ->copyable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('detalles.producto.id')
                    ->label('ID Producto')
                    ->searchable()
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('detalles.producto.codigo')
                    ->label('Cod Producto')
                    ->searchable()
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('detalles.producto.descripcion')
                    ->label('Descripción')
                    ->searchable()
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('detalles.producto.marca.marca')
                    ->label('Marca')
                    ->searchable()
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('pagos.tipoPago.tipo_pago')
                    ->label('Forma de Pago')
                    ->searchable()
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->copyable(),
                Tables\Columns\TextColumn::make('tipo_envio')
                    ->label('Tipo de Envío')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('codigo_destino_guatex')
                    ->label('Código Destino GUATEX')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('municipio_destino_guatex')
                    ->label('Municipio Destino GUATEX')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('punto_destino_guatex')
                    ->label('Punto Destino GUATEX')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('factura.fel_uuid')
                    ->label('Fel No. Autorización')
                    ->sortable()
                    ->copyable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('factura.fel_numero')
                    ->label('Fel No. DTE')
                    ->sortable()
                    ->copyable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('factura.fel_serie')
                    ->label('Fel No. Serie')
                    ->sortable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('factura.fel_fecha')
                    ->label('Fel Fecha')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('anulacion.fel_uuid')
                    ->label('Anulación Autorización')
                    ->sortable()
                    ->copyable()
                    ->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('anulacion.fel_numero')
                    ->label('Anulación No. DTE')
                    ->sortable()
                    ->copyable()
                    ->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('anulacion.fel_serie')
                    ->label('Anulación No. Serie')
                    ->sortable()
                    ->copyable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('anulacion.fel_fecha')
                    ->label('Anulación Fel Fecha')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('anulacion.motivo')
                    ->label('Motivo Anulación')
                    ->sortable()
                    ->copyable()
                    ->searchable()->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('devolucion.fel_uuid')
                    ->label('Devolución Autorización')
                    ->sortable()
                    ->copyable()
                    ->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('devolucion.fel_numero')
                    ->label('Devolución No. DTE')
                    ->sortable()
                    ->copyable()
                    ->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('devolucion.fel_serie')
                    ->label('Devolución No. Serie')
                    ->sortable()
                    ->copyable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('devolucion.fel_fecha')
                    ->label('Devolución Fel Fecha')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('devolucion.motivo')
                    ->label('Motivo Devolución')
                    ->sortable()
                    ->copyable()
                    ->searchable()->toggleable(isToggledHiddenByDefault: true),
                /* Tables\Columns\TextColumn::make('detalles.producto.presentacion.presentacion')
                    ->label('Presentación')
                    ->searchable()
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true), */
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i:s')
                    ->copyable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Actualizado')
                    ->dateTime('d/m/Y H:i:s')
                    ->copyable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                /* SelectFilter::make('tipo_pago_id')
                    ->label('Tipo de Pago')
                    ->multiple()
                    ->options(
                        TipoPago::CLIENTE_PAGOS_ARRAY
                    ), */
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->multiple()
                    ->options(EstadoVentaStatus::class),
            ], layout: FiltersLayout::AboveContentCollapsible)->persistFiltersInSession()
            ->actions([
                ActionGroup::make([
                    Tables\Actions\ViewAction::make(),
                    Action::make('venta')
                        ->icon('heroicon-o-document-arrow-down')
                        ->visible(fn () => Auth::user()?->hasAnyRole(['administrador', 'super_admin', 'auxiliar']))
                        ->modalContent(fn (Venta $record): View => view(
                            'filament.pages.actions.iframe',
                            [
                                'record' => $record,
                                'title' => 'Venta #'.$record->id,
                                'route' => route('pdf.venta', ['id' => $record->id]),
                                'open' => true,
                            ],
                        ))
                        ->modalWidth(MaxWidth::SevenExtraLarge)
                        ->slideOver()
                        ->stickyModalHeader()
                        ->modalSubmitAction(false),
                    Action::make('subirFotoEvidencia')
                        ->label('Subir Foto de Evidencia')
                        ->icon('heroicon-o-camera')
                        ->color('warning')
                        ->visible(function ($record) {
                            $user = \Filament\Facades\Filament::auth()->user();

                            if (! $record->requiere_evidencia_oferta20 || $record->foto_evidencia_oferta20) {
                                return false;
                            }

                            return $user
                                && ($user->id === $record->asesor_id || $user->hasAnyRole(['admin', 'administrador', 'super_admin', 'supervisor']));
                        })
                        ->form([
                            Placeholder::make('instrucciones')
                                ->label('')
                                ->content('Debes permitir el acceso a la cámara y a tu ubicación. La foto debe tomarse en este momento, no se permite seleccionar desde la galería.'),
                            // Cámara en vivo dentro de la página: no hay selector de archivos,
                            // así no se puede subir una foto de la galería ni una reenviada.
                            ViewField::make('foto_evidencia')
                                ->label('Foto de evidencia')
                                ->view('filament.forms.camara-evidencia')
                                ->required()
                                ->validationMessages(['required' => 'Toma la foto con la cámara.']),
                            Grid::make(1)
                                ->extraAttributes(['x-data' => '{}'])
                                ->schema([
                                    Hidden::make('lat')
                                        ->required()
                                        ->extraAttributes(['x-ref' => 'lat']),
                                    Hidden::make('lng')
                                        ->required()
                                        ->extraAttributes(['x-ref' => 'lng']),
                                    Placeholder::make('gps_js')
                                        ->label('')
                                        ->content(new \Illuminate\Support\HtmlString('
                                            <div x-init="
                                                navigator.geolocation.getCurrentPosition(
                                                    (pos) =&gt; {
                                                        $refs.lat.value = pos.coords.latitude;
                                                        $refs.lat.dispatchEvent(new Event(\'input\'));
                                                        $refs.lng.value = pos.coords.longitude;
                                                        $refs.lng.dispatchEvent(new Event(\'input\'));
                                                    },
                                                    () =&gt; {}
                                                )
                                            "></div>
                                        ')),
                                ]),
                        ])
                        ->modalSubmitActionLabel('Guardar foto')
                        ->action(function ($record, array $data) {
                            $ruta = static::guardarFotoCamara((string) $data['foto_evidencia']);

                            if (! $ruta) {
                                Notification::make()
                                    ->title('No se pudo guardar la foto')
                                    ->body('Vuelve a tomar la foto con la cámara. Si sigue fallando, avisa a soporte.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            $record->foto_evidencia_oferta20 = $ruta;
                            $record->foto_evidencia_lat = $data['lat'] ?: null;
                            $record->foto_evidencia_lng = $data['lng'] ?: null;
                            $record->foto_evidencia_capturada_en = now();
                            $record->save();

                            static::estamparEvidenciaEnFoto($record);

                            Notification::make()
                                ->title('Foto de evidencia guardada')
                                ->body('Un administrador debe validar la venta para continuar.')
                                ->success()
                                ->send();
                        }),
                    Action::make('verFotoEvidencia')
                        ->label('Ver Foto de Evidencia')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->visible(fn ($record) => filled($record->foto_evidencia_oferta20))
                        ->modalHeading('Foto de Evidencia - Descuento aplicado')
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Cerrar')
                        ->infolist([
                            ImageEntry::make('foto_evidencia_oferta20')
                                ->label('Foto')
                                ->disk(config('filesystems.disks.s3.driver'))
                                // URL firmada (5 min): se ve aunque el archivo en S3 haya quedado privado.
                                ->visibility('private')
                                ->height(400),
                            TextEntry::make('foto_evidencia_capturada_en')
                                ->label('Fecha y hora de la foto')
                                ->dateTime('d/m/Y H:i:s'),
                            TextEntry::make('ubicacion_gps')
                                ->label('Ubicación GPS')
                                ->state(fn ($record) => ($record->foto_evidencia_lat && $record->foto_evidencia_lng)
                                    ? "{$record->foto_evidencia_lat}, {$record->foto_evidencia_lng}"
                                    : 'No disponible'),
                            InfolistActions::make([
                                InfolistAction::make('abrirEnGoogleMaps')
                                    ->label('Abrir ubicación en Google Maps')
                                    ->icon('heroicon-o-map-pin')
                                    ->color('info')
                                    ->url(fn ($record) => "https://www.google.com/maps?q={$record->foto_evidencia_lat},{$record->foto_evidencia_lng}")
                                    ->openUrlInNewTab()
                                    ->visible(fn ($record) => $record->foto_evidencia_lat && $record->foto_evidencia_lng),
                            ]),
                        ]),
                    Action::make('enviarCodigo')
                        ->label('Enviar Código')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('info')
                        ->visible(function ($record) {
                            $user = \Filament\Facades\Filament::auth()->user();

                            if (! $record->requiere_codigo_confirmacion || $record->codigo_confirmado_en) {
                                return false;
                            }

                            if ($record->requiere_evidencia_oferta20 && ! $record->foto_evidencia_oferta20) {
                                return false;
                            }

                            return $user
                                && ($user->id === $record->asesor_id || $user->hasAnyRole(User::ROLES_ADMIN));
                        })
                        ->disabled(fn ($record) => filled($record->codigo_confirmacion) && ! $record->codigoExpirado())
                        ->tooltip(fn ($record) => (filled($record->codigo_confirmacion) && ! $record->codigoExpirado())
                            ? 'Ya se envió un código vigente hace menos de 5 minutos. Espera a que expire o a que el cliente lo confirme antes de reenviar.'
                            : null)
                        ->requiresConfirmation()
                        ->modalDescription('Se generará un código de 6 dígitos válido por 5 minutos. El código será enviado al cliente para que te lo confirme.')
                        ->action(function ($record) {
                            if (filled($record->codigo_confirmacion) && ! $record->codigoExpirado()) {
                                Notification::make()
                                    ->title('Código todavía vigente')
                                    ->body('Ya existe un código enviado hace menos de 5 minutos. Espera a que expire o a que el cliente lo confirme antes de generar uno nuevo.')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            $record->generarCodigoConfirmacion();
                            $record->save();

                            $numero = $record->telefonoClienteE164();

                            if (! $numero) {
                                Notification::make()
                                    ->title('Código generado, falta número')
                                    ->body('El cliente no tiene un teléfono registrado. Pide a un administrador que le envíe el código manualmente desde "Ver Código".')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            try {
                                app(TwilioSmsService::class)->enviar($numero, $record->mensajeConfirmacionCliente());

                                Notification::make()
                                    ->title('Código enviado')
                                    ->body('Se envió el código por SMS al cliente. Si no le llega, pide a un administrador que se lo envíe manualmente desde "Ver Código".')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                report($e);

                                Notification::make()
                                    ->title('Código generado, no se pudo enviar el SMS')
                                    ->body('Ocurrió un error al enviar el SMS automático. Pide a un administrador que le envíe el código manualmente desde "Ver Código".')
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('verCodigoConfirmacion')
                        ->label('Ver Código')
                        ->icon('heroicon-o-key')
                        ->color('warning')
                        ->visible(function ($record) {
                            $user = \Filament\Facades\Filament::auth()->user();

                            return $record->requiere_codigo_confirmacion
                                && filled($record->codigo_confirmacion)
                                && ! $record->codigo_confirmado_en
                                && $user
                                && $user->hasAnyRole(['super_admin', 'administrador']);
                        })
                        ->modalHeading('Código de confirmación - Descuento aplicado')
                        ->modalWidth(MaxWidth::Large)
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Cerrar')
                        ->infolist([
                            InfolistSection::make('Antes de enviar el código')
                                ->icon('heroicon-o-exclamation-triangle')
                                ->iconColor('warning')
                                ->schema([
                                    TextEntry::make('recordatorio')
                                        ->label('')
                                        ->state('Valida la foto de evidencia ("Ver Foto de Evidencia") y confirma que el descuento esté aplicado correctamente antes de enviar el código.'),
                                    TextEntry::make('productos_oferta')
                                        ->label('Producto(s) con descuento aplicado')
                                        ->weight('medium')
                                        ->state(fn ($record) => $record->detalles()
                                            ->where(fn ($q) => $q->where('oferta_cliente_20', true)->orWhere('aplica_liquidacion', true))
                                            ->with('producto')
                                            ->get()
                                            ->map(fn ($detalle) => $detalle->producto?->descripcion.($detalle->oferta_cliente_20 ? ' (apertura 20%)' : ' (liquidación)'))
                                            ->filter()
                                            ->implode(', ') ?: 'N/A'),
                                ]),
                            InfolistSection::make('Código de confirmación')
                                ->icon('heroicon-o-key')
                                ->iconColor('success')
                                ->columns(2)
                                ->schema([
                                    TextEntry::make('codigo_confirmacion')
                                        ->label('Código')
                                        ->copyable()
                                        ->copyMessage('Código copiado')
                                        ->weight('bold')
                                        ->size('xl')
                                        ->badge()
                                        ->color(fn ($record) => $record->codigoExpirado() ? 'danger' : 'success'),
                                    TextEntry::make('estado_codigo')
                                        ->label('Vigencia')
                                        ->state(fn ($record) => $record->codigoExpirado()
                                            ? 'Expirado. Debe reenviarse.'
                                            : 'Vigente por 5 minutos desde que se generó.')
                                        ->color(fn ($record) => $record->codigoExpirado() ? 'danger' : 'gray'),
                                ]),
                            InfolistSection::make('Mensaje para el cliente')
                                ->description('Cópialo y envíaselo por el medio que uses (WhatsApp, SMS, etc.).')
                                ->icon('heroicon-o-chat-bubble-left-right')
                                ->iconColor('info')
                                ->schema([
                                    TextEntry::make('telefono_cliente')
                                        ->label('Número del cliente')
                                        ->copyable()
                                        ->copyMessage('Número copiado')
                                        ->weight('medium')
                                        ->state(function ($record) {
                                            $cliente = $record->cliente;
                                            $numero = $cliente?->whatsapp ?: $cliente?->telefono;

                                            if (! $numero) {
                                                return 'Sin número registrado';
                                            }

                                            return trim(($cliente?->codigo_area ? "{$cliente->codigo_area} " : '').$numero);
                                        }),
                                    TextEntry::make('mensaje')
                                        ->label('')
                                        ->copyable()
                                        ->copyMessage('Mensaje copiado')
                                        ->columnSpanFull()
                                        ->state(fn ($record) => $record->mensajeConfirmacionCliente()),
                                ]),
                        ]),
                    Action::make('ingresarCodigo')
                        ->label('Ingresar Código')
                        ->icon('heroicon-o-lock-open')
                        ->color('success')
                        ->visible(function ($record) {
                            $user = \Filament\Facades\Filament::auth()->user();

                            return $record->estado === EstadoVentaStatus::ValidacionPago
                                && $record->requiere_codigo_confirmacion
                                && filled($record->codigo_confirmacion)
                                && ! $record->codigo_confirmado_en
                                && $user
                                && ($user->id === $record->asesor_id || $user->hasAnyRole(User::ROLES_ADMIN));
                        })
                        ->modalWidth(MaxWidth::Small)
                        ->form([
                            Placeholder::make('instrucciones')
                                ->label('')
                                ->content('Pide al cliente el código de 6 dígitos que le compartieron y escríbelo aquí.'),
                            TextInput::make('codigo')
                                ->label('Código de confirmación')
                                ->required()
                                ->maxLength(6)
                                ->rule('regex:/^[0-9]{6}$/')
                                ->extraInputAttributes([
                                    'inputmode' => 'numeric',
                                    'autocomplete' => 'one-time-code',
                                    'style' => 'text-align: center; font-size: 1.5rem; font-family: monospace; letter-spacing: 0.5em;',
                                ]),
                        ])
                        ->action(function ($record, array $data) {
                            if ($record->codigoExpirado()) {
                                Notification::make()
                                    ->title('El código expiró')
                                    ->body('Deben pasar menos de 5 minutos desde que se generó. Usa "Enviar Código" para generar uno nuevo.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            if ($record->requiere_evidencia_oferta20 && ! $record->foto_evidencia_oferta20) {
                                Notification::make()
                                    ->title('Falta la foto de evidencia')
                                    ->body('Debe subirse la foto de evidencia antes de confirmar el código.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            if (trim((string) $data['codigo']) !== $record->codigo_confirmacion) {
                                Notification::make()
                                    ->title('Código incorrecto')
                                    ->body('El código ingresado no coincide.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            $record->codigo_confirmado_en = now();

                            if ($record->requiere_validacion_pago) {
                                $record->save();

                                Notification::make()
                                    ->title('Código confirmado')
                                    ->body('Falta validar el pago para generar la factura.')
                                    ->success()
                                    ->send();

                                return;
                            }

                            try {
                                DB::transaction(function () use ($record) {
                                    $record->estado = 'creada';
                                    $record->save();

                                    VentaController::facturar($record);
                                });

                                Notification::make()
                                    ->title('Venta confirmada')
                                    ->body('El código fue validado y se generó la factura.')
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title('Error al confirmar la venta')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->persistent()
                                    ->send();
                            }
                        }),
                    Action::make('validarPago')
                        ->label('Validar')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(function ($record) {
                            $user = \Filament\Facades\Filament::auth()->user();

                            return $record->estado === EstadoVentaStatus::ValidacionPago
                                && $user
                                && $user->hasAnyRole(['admin', 'administrador', 'super_admin']);
                        })
                        ->requiresConfirmation()
                        ->action(function ($record) {
                            if ($record->requiere_evidencia_oferta20 && ! $record->foto_evidencia_oferta20) {
                                Notification::make()
                                    ->title('Falta la foto de evidencia')
                                    ->body('Debe subirse la foto de evidencia antes de validar esta venta.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            if ($record->requiere_codigo_confirmacion && ! $record->codigo_confirmado_en) {
                                Notification::make()
                                    ->title('Falta confirmar el código')
                                    ->body('El asesor debe ingresar el código de confirmación del cliente antes de validar esta venta.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            try {
                                DB::transaction(function () use ($record) {
                                    $record->estado = 'creada';
                                    $record->save();

                                    VentaController::facturar($record);
                                });

                                Notification::make()
                                    ->title('Venta validada')
                                    ->body('La venta ha sido confirmada y se generó la factura.')
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title('Error al validar la venta')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->persistent()
                                    ->send();
                            }
                        }),
                    Action::make('anularPago')
                        ->label('Anular Venta')
                        ->icon('heroicon-o-check-circle')
                        ->color('danger')
                        ->visible(function ($record) {
                            $user = \Filament\Facades\Filament::auth()->user();

                            return $record->estado === EstadoVentaStatus::ValidacionPago
                                && $user
                                && $user->hasAnyRole(['admin', 'administrador', 'super_admin']);
                        })
                        ->requiresConfirmation()
                        ->action(function ($record) {
                            $record->estado = 'anulada';
                            $record->save();

                            Notification::make()
                                ->title('Venta anulada')
                                ->body('La venta ha sido anulada.')
                                ->success()
                                ->send();
                        }),
                    Action::make('factura')
                        ->icon('heroicon-o-document-arrow-down')
                        ->visible(fn ($record) => $record && Auth::user()->can('factura', $record))
                        ->modalContent(fn (Venta $record): View => view(
                            'filament.pages.actions.iframe',
                            [
                                'record' => $record,
                                'title' => 'Factura Venta #'.$record->id,
                                'route' => route('pdf.factura.venta', ['id' => $record->id]),
                                'open' => true,
                            ],
                        ))
                        ->modalWidth(MaxWidth::SevenExtraLarge)
                        ->slideOver()
                        ->stickyModalHeader()
                        ->modalSubmitAction(false),
                    Action::make('nota_credito')
                        ->icon('heroicon-o-document-arrow-down')
                        ->visible(fn ($record) => Auth::user()->can('credit_note', $record))
                        ->modalContent(fn (Venta $record): View => view(
                            'filament.pages.actions.iframe',
                            [
                                'record' => $record,
                                'title' => 'Factura Venta #'.$record->id,
                                'route' => route('pdf.nota-credito.venta', ['id' => $record->id]),
                                'open' => true,
                            ],
                        ))
                        ->modalWidth(MaxWidth::SevenExtraLarge)
                        ->slideOver()
                        ->stickyModalHeader()
                        ->modalSubmitAction(false),
                    /* Action::make('facturar')
                        ->label('Facturar')
                        ->requiresConfirmation()
                        ->icon('heroicon-o-document-text')
                        ->color('indigo')
                        ->action(fn (Venta $record) => VentaController::facturar($record))
                        ->visible(fn ($record) => Auth::user()->can('facturar', $record)), */
                    Action::make('enviar')
                        ->label('Agregar Destino GUATEX')
                        ->color('success')
                        ->icon('heroicon-o-truck')
                        ->requiresConfirmation()
                        ->modalSubmitAction(fn ($action) => $action->extraAttributes(['wire:loading.attr' => 'disabled']))
                        ->modalCancelAction(fn ($action) => $action->extraAttributes(['wire:loading.attr' => 'disabled']))
                        ->form(function (Venta $record) {
                            $direcciones = $record->cliente->direcciones;

                            if ($direcciones->isEmpty()) {
                                return [
                                    Placeholder::make('error_direccion')
                                        ->label('')
                                        ->content('El cliente no tiene direccion agregada'),
                                ];
                            }

                            return [
                                Select::make('direccion_id')
                                    ->label('Seleccionar Dirección')
                                    ->options($direcciones->mapWithKeys(function ($d) {
                                        return [$d->id => "{$d->direccion} - {$d->referencia} - {$d->municipio->municipio} - {$d->departamento->departamento}"];
                                    }))
                                    ->required()
                                    ->live()
                                    ->searchable(),

                                Select::make('destino_guatex')
                                    ->label('Destino GUATEX')
                                    ->options(fn (Get $get) => static::opcionesGuatex($get('direccion_id')))
                                    ->required()
                                    ->searchable()
                                    ->loadingMessage('Cargando destinos...')
                                    ->disabled(fn (Get $get) => ! $get('direccion_id')),

                                TextInput::make('paquetes')
                                    ->numeric()
                                    ->default(1),
                            ];
                        })
                            ->action(function (array $data, Venta $record) {

                                DB::transaction(function () use ($data, $record) {

                                    $destino = json_decode($data['destino_guatex'], true);

                                    $record->update([
                                        'codigo_destino_guatex'    => $destino['CODIGO'],
                                        'municipio_destino_guatex' => $destino['MUNI'],
                                        'punto_destino_guatex'     => $destino['PUNTO_COBERTURA'],
                                        'paquetes'          => $data['paquetes'],
                                    ]);

                                    $service = app(\App\Services\GuatexService::class);
                                    $guia = $service->generarYGuardarGuia(
                                        venta: $record,
                                        paquetes: $data['paquetes'],
                                        direccionId: $data['direccion_id'],
                                        tipo: 'paquetes'
                                    );

                                    $record->update([
                                        'tracking' => $guia->tracking,
                                        'estado'   => \App\Enums\EstadoVentaStatus::Enviado,
                                    ]);

                                });

                                    Notification::make()
                                        ->title('Guía GUATEX generada correctamente')
                                        ->success()
                                        ->send();
                            })
                            ->visible(fn ($record) => Auth::user()->can('liquidate', $record) && $record->tipo_envio == "guatex" && $record->estado == \App\Enums\EstadoVentaStatus::Creada),
                    Action::make('ver_guia_guatex')
                        ->label('Ver guía GUATEX')
                        ->icon('heroicon-o-document-arrow-down')
                        ->modalContent(fn (Venta $record): View => view(
                            'filament.pages.actions.iframe',
                            [
                                'record' => $record,
                                'title'  => 'Guía GUATEX #'.$record->tracking,
                                'route'  => route('guatex.generar_guias_pdf', ['id' => $record->id]),
                                'open'   => true,
                            ]
                        ))
                        ->modalWidth(MaxWidth::SevenExtraLarge)
                        ->slideOver()
                        ->stickyModalHeader()
                        ->modalSubmitAction(false)
                        ->visible(fn (Venta $record) =>
                            $record->tracking !== null
                        ),
                    Action::make('historial_guatex')
                        ->label('Historial Guatex')
                        ->icon('heroicon-o-document-magnifying-glass')
                        ->color('gray')
                        ->modalHeading(fn (Venta $record) => "Historial de Guía #{$record->tracking}")
                        ->modalContent(function (Venta $record) {
                            $controller = app(\App\Http\Controllers\GUATEXController::class);
                            $movimientosJson = $controller->consultarTracking($record->tracking);
                            $movimientos = json_decode($movimientosJson, true);
                            
                            return view('filament.pages.actions.guatex-tracking', [
                                'movimientos' => $movimientos
                            ]);
                        })
                        ->modalSubmitAction(false)
                        ->modalWidth(MaxWidth::FourExtraLarge)
                        ->visible(fn (Venta $record) => $record->tracking !== null),
                    Action::make('eliminar_guia_guatex')
                        ->label('Eliminar guía GUATEX')
                        ->color('danger')
                        ->icon('heroicon-o-x-circle')
                        ->requiresConfirmation()
                        ->modalHeading('Eliminar guía GUATEX')
                        ->modalDescription('Esta acción eliminará la guía en GUATEX y no se puede deshacer.')
                        ->action(function (Venta $record) {

                            if (! $record->tracking) {
                                Notification::make()
                                    ->title('La venta no tiene guía asignada')
                                    ->warning()
                                    ->send();
                                return;
                            }

                            DB::transaction(function () use ($record) {

                                $service = app(\App\Services\GuatexService::class);

                                $service->eliminarGuia($record->tracking);

                                $record->guias()->delete();

                                $record->update([
                                    'tracking' => null,
                                    'estado'   => \App\Enums\EstadoVentaStatus::Creada,
                                ]);
                            });

                            Notification::make()
                                ->title('Guía GUATEX eliminada correctamente')
                                ->success()
                                ->send();
                        })
                        ->visible(fn (Venta $record) =>
                            $record->tracking !== null &&
                            $record->estado === \App\Enums\EstadoVentaStatus::Enviado
                        ),
                    Action::make('tracking')
                        ->label('Agregar Tracking')
                        ->color('warning')
                        ->icon('heroicon-o-map-pin')
                        ->visible(fn ($record) => $record->estado === EstadoVentaStatus::Enviado)
                        ->form([
                            TextInput::make('tracking')
                                ->label('Código de Tracking')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('paquetes')
                                ->label('Cantidad de Paquetes')
                                ->required()
                                ->numeric()
                                ->minValue(1)
                                ->default(1),
                        ])
                        ->fillForm(fn (Venta $record): array => [
                            'tracking' => $record->tracking,
                            'paquetes' => $record->paquetes ?? 1,
                        ])
                        ->action(function (array $data, Venta $record): void {
                            $record->tracking = $data['tracking'];
                            $record->paquetes = $data['paquetes'];
                            $record->save();

                            Notification::make()
                                ->title('Tracking agregado')
                                ->body('El código de tracking y paquetes han sido guardados correctamente.')
                                ->success()
                                ->send();
                        }),
                    Action::make('liquidate')
                        ->label('Liquidar')
                        ->color('success')
                        ->requiresConfirmation()
                        ->icon('heroicon-o-clipboard-document-check')
                        ->action(fn (Venta $record) => VentaController::liquidar($record))
                        ->visible(fn ($record) => Auth::user()->can('liquidate', $record)),
                    Action::make('finalizar')
                        ->label('Finalizar')
                        ->color('info')
                        ->requiresConfirmation()
                        ->icon('heroicon-o-paper-airplane')
                        ->action(fn (Venta $record) => VentaController::liquidar($record))
                        ->visible(fn ($record) => Auth::user()->can('finalziar', $record)),
                    Action::make('annular')
                        ->label('Anular')
                        ->color('danger')
                        ->icon('heroicon-o-x-circle')
                        ->requiresConfirmation()
                        ->action(fn (array $data, Venta $record) => VentaController::anular($data, $record))
                        ->form([
                            Textarea::make('motivo')
                                ->label('Motivo de Anulación')
                                ->minLength(10)
                                ->required(),
                        ])
                        ->visible(fn ($record) => Auth::user()->can('annular', $record)),
                    Action::make('return')
                        ->label('Devolver')
                        ->color('orange')
                        ->slideOver()
                        ->closeModalByClickingAway(false)
                        ->modalWidth(MaxWidth::SixExtraLarge)
                        ->icon('tabler-truck-return')
                        ->visible(fn ($record) => Auth::user()->can('return', $record))
                        ->fillForm(fn (Venta $record): array => [
                            'motivo' => $record->motivo,
                            'detalles' => $record->detalles->map(function ($detalle) {
                                return [
                                    'id' => $detalle->id,
                                    'producto_id' => $detalle->producto_id,
                                    'cantidad' => $detalle->cantidad,
                                    'devuelto' => $detalle->devuelto,
                                    'codigo_nuevo' => $detalle->producto->codigo ?? '',
                                ];
                            })->toArray(),
                        ])
                        ->form([
                            Grid::make(['default' => 1, 'md' => 6])
                                ->schema([
                                    Textarea::make('motivo')
                                        ->required()
                                        ->label('Motivo de Devolución')
                                        ->minLength(10)
                                        ->columnSpan(['default' => 1, 'md' => 4]),
                                    // TextInput::make('costo_envio')
                                    //     ->label('Costo Envío')
                                    //     ->columnSpan(1)
                                    //     ->disabled(),
                                    // TextInput::make('apoyo')
                                    //     ->label('Apoyo')
                                    //     ->inputMode('decimal')
                                    //     ->rule('numeric')
                                    //     ->columnSpan(1)
                                    //     ->minValue(0)
                                    //     ->default(0)
                                    //     ->required(),
                                ]),
                            Repeater::make('detalles')
                                ->label('')
                                ->collapsible()
                                ->addable(false)
                                ->deletable(false)
                                ->schema([
                                    Select::make('producto_id')
                                        ->label('Producto')
                                        ->options(function (Get $get, $record) {
                                            // Solo cargar los productos que están en esta venta específica
                                            if (! $record) {
                                                return [];
                                            }

                                            return ProductoController::getProductosDeVenta($record->id);
                                        })
                                        ->getOptionLabelFromRecordUsing(fn (Producto $record, Get $get) => ProductoController::renderProductos($record, 'venta', 1))
                                        ->allowHtml()
                                        ->disabled() // Deshabilitado porque ya está pre-seleccionado
                                        ->required(),
                                    Grid::make(4)
                                        ->schema([
                                            TextInput::make('cantidad')
                                                ->label('Cantidad')
                                                ->disabled(),
                                            TextInput::make('devuelto')
                                                ->label('Devuelto')
                                                ->inputMode('decimal')
                                                ->rule('numeric')
                                                ->minValue(0)
                                                ->default(0)
                                                ->required(),
                                            TextInput::make('codigo_nuevo')
                                                ->label('Nuevo Código (Marchamo)')
                                                ->required()
                                                ->dehydrated(true)
                                                ->columnSpan(2),
                                            // TextInput::make('devuelto_mal')
                                            //     ->label('De lo Devuelto, Cuánto está Mal?')
                                            //     ->inputMode('decimal')
                                            //     ->rule('numeric')
                                            //     ->minValue(0)
                                            //     ->default(0)
                                            //     ->required(),
                                        ]),
                                ]),
                        ])
                        ->action(function (array $data, Venta $record): void {
                            VentaController::devolver($data, $record);
                        }),
                ])
                    ->link()
                    ->label('Acciones'),
            ], position: ActionsPosition::BeforeColumns)
            ->bulkActions([
                BulkAction::make('liquidar')
                    ->label('Liquidar')
                    ->color('success')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->closeModalByClickingAway(false)
                    ->fillForm([
                        'no_documento' => '',
                    ])
                    ->form([
                        Grid::make(2)
                            ->schema([
                                Select::make('tipo_pago_id')
                                    ->label('Tipo de Pago')
                                    ->relationship('tipo_pago', 'tipo_pago', fn (Builder $query) => $query->whereIn('tipo_pago', TipoPago::FORMAS_PAGO_VENTA))
                                    ->required()
                                    ->preload()
                                    ->placeholder('Seleccione')
                                    ->live(),
                                //     TextInput::make('monto')
                                //         ->label('Monto')
                                //         ->prefix('Q')
                                //         ->live(onBlur: true)
                                //         ->inputMode('decimal')
                                //         ->rule('numeric')
                                //         ->minValue(1)
                                //         ->required(),
                                TextInput::make('no_documento')
                                    ->label('No. Documento o Autorización'),
                                // DatePicker::make('fecha_transaccion')
                                //     ->default(now())
                                //     ->required(),
                            ]),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        VentaController::liquidarBulk($records, $data);
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVentas::route('/'),
            'create' => Pages\CreateVenta::route('/create'),
            'view' => Pages\ViewVenta::route('/{record}'),
            'edit' => Pages\EditVenta::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with([
                'detalles.producto',
                'cliente',
                'asesor',
                'bodega',
                'pagos.tipoPago',
                'factura',
            ]);

        $user = \Filament\Facades\Filament::auth()->user();

        if ($user->hasAnyRole(['administrador', 'super_admin', 'auxiliar'])) {
            return $query;
        }

        if ($user && $user->bodegas()->exists()) {
            $bodegaIds = $user->bodegas->pluck('id')->toArray();

            return $query->whereIn('bodega_id', $bodegaIds);
        }

        return $query->whereRaw('1 = 0');
    }

    public static function canCreate(): bool
    {
        return ! static::hayBloqueo();
    }

    public static function hayBloqueo(): bool
    {
        // Se consulta una vez por petición: lo piden la navegación de cada recurso (~60 veces por página)
        $attrs = request()->attributes;
        if (! $attrs->has('venta.hay_bloqueo')) {
            $attrs->set('venta.hay_bloqueo', Venta::where('estado', 'validacion_pago')
                ->where('requiere_validacion_pago', true)
                ->where('created_at', '<=', now()->subHour())
                ->exists());
        }

        return $attrs->get('venta.hay_bloqueo');
    }

    /**
     * Graba la ubicación GPS y la fecha/hora de captura directamente sobre los
     * píxeles de la foto de evidencia, para que el dato viaje con la imagen
     * aunque se descargue por separado.
     */
    /**
     * Guarda la foto tomada con la cámara en vivo (data URL JPEG generado en el navegador).
     * Devuelve la ruta en el disco o null si el contenido no es una imagen válida.
     */
    protected static function guardarFotoCamara(string $dataUrl): ?string
    {
        if (! preg_match('#^data:image/jpeg;base64,(.+)$#s', $dataUrl, $m)) {
            return null;
        }

        $binario = base64_decode($m[1], true);

        if ($binario === false || strlen($binario) > 8 * 1024 * 1024
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($binario) !== 'image/jpeg') {
            return null;
        }

        $ruta = trim((string) config('filesystems.upload_directory'), '/').'/'.Str::uuid().'.jpg';
        $ruta = ltrim($ruta, '/');

        // Sin 'public': el bucket no permite ACL y S3 rechaza el archivo (sin lanzar error).
        // La foto se muestra con URL firmada, así que no necesita ser pública.
        if (! Storage::disk(config('filesystems.disks.s3.driver'))->put($ruta, $binario)) {
            return null;
        }

        return $ruta;
    }

    protected static function estamparEvidenciaEnFoto(Venta $record): void
    {
        if (! $record->foto_evidencia_oferta20) {
            return;
        }

        $disco = Storage::disk(config('filesystems.disks.s3.driver'));
        $contenido = $disco->get($record->foto_evidencia_oferta20);

        if (! $contenido) {
            return;
        }

        $imagen = InterventionImage::make($contenido);

        $lineas = [
            sprintf('GPS: %s, %s', $record->foto_evidencia_lat, $record->foto_evidencia_lng),
            $record->foto_evidencia_capturada_en->format('d/m/Y H:i:s'),
        ];

        $tamanoFuente = max(16, (int) round($imagen->width() * 0.03));
        $alturaLinea = $tamanoFuente + 10;
        $alturaBanda = ($alturaLinea * count($lineas)) + 10;
        $fuente = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');

        $imagen->rectangle(
            0,
            $imagen->height() - $alturaBanda,
            $imagen->width(),
            $imagen->height(),
            fn ($draw) => $draw->background('rgba(0, 0, 0, 0.55)')
        );

        $y = $imagen->height() - $alturaBanda + 5;

        foreach ($lineas as $linea) {
            $imagen->text($linea, 15, $y, function ($font) use ($fuente, $tamanoFuente) {
                $font->file($fuente);
                $font->size($tamanoFuente);
                $font->color('#ffffff');
                $font->valign('top');
            });

            $y += $alturaLinea;
        }

        // Sin 'public': el bucket no permite ACL y S3 rechazaría el archivo (sin lanzar error).
        $disco->put($record->foto_evidencia_oferta20, (string) $imagen->encode());
    }

    protected static function opcionesGuatex($direccionId): array
    {
        if (! $direccionId) {
            return [];
        }

        $direccion = Direccion::with(['departamento', 'municipio'])
            ->find($direccionId);

        if (
            ! $direccion ||
            ! $direccion->departamento ||
            ! $direccion->municipio
        ) {
            return [];
        }

        $destinos = app(\App\Http\Controllers\GUATEXController::class)
            ->obtenerDestinos(
                $direccion->departamento->departamento
            );

        if (! is_array($destinos) || empty($destinos)) {
            return [];
        }

        return collect($destinos)->mapWithKeys(function ($destino) {
            $frecuencia = $destino['FRECUENCIA_VISITA'] ?? 'No especificada';

            return [
                json_encode($destino) =>
                    "{$destino['CODIGO']} - {$destino['NOMBRE']} - {$destino['MUNICIPIO']} - {$destino['DEPARTAMENTO']} - {$frecuencia}",
            ];
        })->toArray();
    }
}
