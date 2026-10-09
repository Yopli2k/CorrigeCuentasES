# FacturaScripts
Software de código abierto de facturación y contabilidad para pequeñas y medianas empresas.
Software ERP de código abierto. Construido sobre PHP, utilizando componentes Symfony y Bootstrap 5.
Fácil y potente.

# CorrigeCuentasES
Plugin para FacturaScripts que verifica y corrige las cuentas del plan contable español (niveles 1 a 4)
en el ejercicio seleccionado, creando automáticamente las cuentas que falten tomando los datos del
archivo `defaultPlan.csv` del Core.

## Funcionamiento
Desde el menú **Contabilidad → Cuentas**, aparece un botón **Corregir cuentas ESP** (solo visible para
administradores). Al pulsarlo se abre un modal donde se selecciona el ejercicio a revisar.

Al confirmar, el plugin comprueba cada cuenta de nivel 1 a 4 definida en el plan contable por defecto del
país configurado en FacturaScripts. Las cuentas que ya existen en el ejercicio se dejan intactas; las que
faltan se crean con la descripción y cuenta especial del CSV.

## Nombre de carpeta
Como con todos los plugins, la carpeta se debe llamar igual que el plugin. En este caso **CorrigeCuentasES**.

## Más información
- [Información general](https://www.facturascripts.com)

## Documentación / Issues / Feedback
https://www.facturascripts.com

## Otros plugins del mismo autor
- [Documentos Recurrentes](https://facturascripts.com/plugins/documentosrecurrentes): Generación periódica de facturas, albaranes, pedidos y presupuestos de compra y venta
- [Recursos Humanos](https://facturascripts.com/plugins/humanresources): Gestión del personal, sus datos laborales y control de presencia
- [Producción](https://facturascripts.com/plugins/produccion): Fabricación de artículos a partir de otros del almacén mediante recetas
- [Producto Pack](https://facturascripts.com/plugins/productopack): Productos formados por un conjunto de otros productos que se desglosan en los documentos
- [Pagos Múltiples](https://facturascripts.com/plugins/pagosmultiples): Cobros y pagos de varios recibos en un único asiento contable y gestión de talones
- [LawFirm](https://facturascripts.com/plugins/lawfirm): Solución sectorial para despachos de abogacía
- CourseManagement: Solución sectorial para gestión de cursos de formación subvencionados
- GestionVeterinaria: Solución sectorial para la administración de una clínica veterinaria

Más información en [ERP Developer](https://www.erpdeveloper.es)

## Enlaces de interés
- [Cómo instalar plugins en FacturaScripts](https://facturascripts.com/publicaciones/como-instalar-un-plugin-en-facturascripts)
- [Programa para hacer facturas gratis](https://facturascripts.com/programa-para-hacer-facturas)
- [Cómo instalar FacturaScripts en Windows](https://facturascripts.com/instalar-windows)
