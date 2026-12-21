<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmpresaDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Senselab - Empresa de desarrollo de software especializada
     * en soluciones empresariales, facturación electrónica y sistemas ERP.
     */
    public function run(): void
    {
        $existingEmpresa = DB::table('empresas')->where('nombre', 'Senselab')->first();
        if ($existingEmpresa) {
            $this->command->info('✓ Empresa Senselab ya existe (ID: ' . $existingEmpresa->id . '). Omitiendo creación.');
            return;
        }

        $regimenId = DB::table('regimenes_tributarios')
            ->where('codigo', 'TRADICIONAL')
            ->orWhere('nombre', 'like', '%Tradicional%')
            ->value('id')
            ?? DB::table('regimenes_tributarios')->orderBy('id')->value('id');

        $empresa = [
            'regimen_tributario_id' => $regimenId, // Régimen Tradicional
            'nombre' => 'Senselab',
            'nombre_comercial' => 'Senselab',
            'razon_social' => 'Senselab Sociedad Anónima',
            'tipo_identificacion' => '02', // 02 = Jurídica
            'num_identificacion_dgt' => '3-101-876543', // Cédula jurídica ficticia
            'actividad_economica_principal' => '620100', // Actividades de programación informática
            'proveedor_sistemas' => 'Senselab',
            'email' => 'info@senselab.com',
            'telefono' => '+(506)0000-0000',
            'direccion' => 'Tibás, San José, Costa Rica. Del Más x Menos 300m Norte, 50m Este.',
            'provincia' => '1', // San José
            'canton' => '07', // Tibás
            'distrito' => '01', // San Juan
            'subdominio' => 'senselab',
            'moneda_defecto' => 'CRC',
            'activo' => true,
            'eliminado' => false,
        ];

        $empresaId = DB::table('empresas')->insertGetId($empresa);

        // Crear sucursal principal (Oficina Central)
        DB::table('sucursales')->insert([
            'empresa_id' => $empresaId,
            'nombre' => 'Oficina Central - Casa Matriz',
            'direccion' => 'Tibás, San José, Costa Rica. Del Más x Menos 300m Norte, 50m Este.',
            'telefono' => '+(506)0000-0000',
            'email' => 'central@senselab.com',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->command->info('✓ Empresa Senselab creada exitosamente (ID: ' . $empresaId . ')');
        $this->command->info('   Cédula Jurídica: 3-101-876543');
        $this->command->info('   Email: info@senselab.com');
    }
}
