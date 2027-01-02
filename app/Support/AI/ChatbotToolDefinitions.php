<?php

declare(strict_types=1);

namespace App\Support\AI;

/**
 * Declaraciones nativas `functionDeclarations` (Gemini Function Calling — FASE 71.1)
 * para las herramientas ERP del Chatbot multi-tenant.
 */
final class ChatbotToolDefinitions
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function declarations(): array
    {
        return [
            [
                'name' => 'get_sales_summary',
                'description' => 'Obtiene el resumen de ventas del mes actual y del día de la empresa.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => (object) [],
                ],
            ],
            [
                'name' => 'get_inventory_status',
                'description' => 'Obtiene el estado general del inventario de productos activos.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => (object) [],
                ],
            ],
            [
                'name' => 'get_low_stock_products',
                'description' => 'Lista productos cuyo stock actual está por debajo del mínimo configurado.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'limit' => [
                            'type' => 'INTEGER',
                            'description' => 'Cantidad máxima de productos a retornar (1-20).',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'get_pending_invoices',
                'description' => 'Obtiene el resumen de cuentas por cobrar y facturas pendientes o vencidas.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => (object) [],
                ],
            ],
            [
                'name' => 'get_top_products',
                'description' => 'Lista los productos más vendidos del período reciente.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'limit' => [
                            'type' => 'INTEGER',
                            'description' => 'Cantidad máxima de productos (1-10).',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'get_top_customers',
                'description' => 'Lista los clientes con mayor volumen de compra.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'limit' => [
                            'type' => 'INTEGER',
                            'description' => 'Cantidad máxima de clientes (1-10).',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'get_daily_stats',
                'description' => 'Obtiene métricas rápidas y estadísticas operativas del día actual.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => (object) [],
                ],
            ],
            [
                'name' => 'search_product',
                'description' => 'Busca productos del catálogo por nombre o código.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'query' => [
                            'type' => 'STRING',
                            'description' => 'Texto de búsqueda de producto.',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'search_customer',
                'description' => 'Busca clientes activos por nombre o número de identificación.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'query' => [
                            'type' => 'STRING',
                            'description' => 'Texto de búsqueda de cliente.',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
        ];
    }
}
