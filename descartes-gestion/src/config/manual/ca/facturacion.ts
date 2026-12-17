import type { CapituloManual } from '../types'

export const capituloFacturacion: CapituloManual = {
  id: 'facturacion',
  numero: '6',
  titulo: 'Facturació i Comptabilitat',
  descripcion:
    'Generació automàtica i manual de factures, albarans pendents, impressió de factures i rebuts, diari, retrocés rectificatiu, traspàs comptable, Factura-e i SII.',
  guias: [
    {
      id: 'facturacion-generacion',
      titulo: 'Generació automàtica de factures',
      resumen:
        'Com facturar en lot els albarans de crèdit pendents, revisar la previsió abans d\'emetre i enviar el PDF per correu als clients configurats.',
      rutas: ['/facturacion', '/facturacion/generacion'],
      etiquetas: [
        'facturació',
        'generació de factures',
        'facturar albarans',
        'albarans pendents',
        'lot',
        'prefactures',
        'sèries',
        'numeració',
        'email',
      ],
      pasos: [
        {
          titulo: 'Configura les opcions de facturació',
          detalle:
            'Al panell esquerre, dins de Facturació, tria l\'Empresa, la F. factur., l\'Agrupació (Separar fact./abonaments o Agrupar fact. i abonaments), el Tipus fact. (Factures o Pre-Factures), el Tipus client (Normals, Facturació manual o Tots), la Selecció (Tots, Amb Prefactura o Sense Prefactura) i, si ho necessites, un Imp. mínim, un Text a la factura o l\'Idioma dels rètols.',
        },
        {
          titulo: 'Acota els intervals d\'albarans',
          detalle:
            'A Intervals indica els rangs Des de / Fins a de Botiga, Lloc, Data, Venedor, Client, Albarà i F.Pagament. Pots fer servir la lupa al costat de Venedor, Client i F.Pagament per cercar codis; si només tries el valor Des de, es replica a Fins a per evitar facturar de més.',
        },
        {
          titulo: 'Comprova la previsió amb Consultar',
          detalle:
            'Prem Consultar per calcular els albarans pendents i les factures previstes sense emetre encara cap document. Revisa el resum d\'Albarans, Factures i Import i filtra les columnes de la taula si vols verificar un client concret.',
        },
        {
          titulo: 'Emet les factures amb Executar',
          detalle:
            'Quan la previsió sigui correcta, prem Executar a la barra superior i confirma l\'avís. El sistema numera i genera les factures (o pre-factures) segons l\'empresa seleccionada i envia el PDF per email als clients que ho tinguin configurat.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Facturació mensual de clients a crèdit',
          escenario:
            'Al tancament de mes necessites facturar tots els albarans de crèdit normals de la teva botiga amb data fins a final de mes.',
          resultado:
            'Selecciones la teva Empresa, indiques F. factur. i Data Fins a de final de mes, deixes Tipus client a Normals, prems Consultar per revisar el total previst i finalment Executar.',
        },
      ],
      consejos: [
        'Si marques Albarans de totes les empreses, s\'inclouran albarans emesos per altres botigues, però les factures sortiran emeses i numerades amb l\'Empresa triada.',
        'L\'opció Imp. mínim omet els grups la suma dels quals no arribi a aquest import i t\'informa de quants grups han quedat sota mínim.',
        'Accedir a /facturacion redirigeix directament a aquesta pantalla de Generació de factures.',
      ],
    },
    {
      id: 'facturacion-manual',
      titulo: 'Generació de factures manual i albarans periòdics',
      resumen:
        'Com seleccionar manualment quins albarans pendents facturar, forçar número o forma de cobrament i generar albarans periòdics.',
      rutas: ['/facturacion/manual'],
      etiquetas: [
        'facturació manual',
        'generador manual',
        'seleccionar albarans',
        'albarans periòdics',
        'gen.alb',
        'prefactura',
        'número de factura',
      ],
      pasos: [
        {
          titulo: 'Defineix les opcions i filtres de cerca',
          detalle:
            'A Facturació indica Empresa, F. factur., Agrupació, Tipus (Factures o Pre-Factures), Tipus client i Selecció. Opcionalment pots indicar un número concret a Factura (o deixar Auto) i una F. cobrament diferent de la del client.',
        },
        {
          titulo: 'Cerca els albarans pendents',
          detalle:
            'A Filtres cerca acota per Data, Albarà o Client (amb lupa) i prem Cercar. A la taula pots ordenar per capçalera i escriure als filtres de columna per localitzar albarans concrets.',
        },
        {
          titulo: 'Marca els albarans i executa la facturació',
          detalle:
            'Selecciona les files que vulguis facturar (o marca la casella de capçalera per seleccionar totes les visibles), comprova el comptador d\'Albarans i Import i prem Executar.',
        },
        {
          titulo: 'Imprimeix o envia per correu les factures generades',
          detalle:
            'En emetre factures (no pre-factures), s\'obre la vista per imprimir o enviar per correu electrònic indicant el destinatari si cal.',
        },
        {
          titulo: 'Genera albarans periòdics amb Gen.Alb',
          detalle:
            'Si treballes amb quotes o albarans periòdics, prem Gen.Alb a la barra superior, indica el període de dates i genera els albarans pendents abans de facturar-los.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Facturar dos albarans concrets d\'un client',
          escenario:
            'Un client et demana factura només de dos lliuraments de la setmana i vol que aparegui una nota a la factura.',
          resultado:
            'Cerques per aquest Client, escrius el text a Text a la factura, marques únicament aquests dos albarans a la taula i prems Executar.',
        },
      ],
      consejos: [
        'Si no apareixen albarans al llistat, revisa el filtre Tipus client (per defecte Tots) i comprova que la venda estigui finalitzada com a albarà.',
        'Els filtres de columna acoten quines files queden visibles i, per tant, quines es marquen en seleccionar-les totes.',
      ],
    },
    {
      id: 'facturacion-albaranes-pendientes',
      titulo: 'Consulta d\'albarans pendents de facturar',
      resumen:
        'Com revisar els albarans encara sense facturar, veure el seu detall complet, imprimir un albarà individual o previsualitzar el llistat.',
      rutas: ['/facturacion/albaranes-pendientes'],
      etiquetas: [
        'albarans pendents',
        'pendents de facturar',
        'sense facturar',
        'llistat albarans',
        'prefactura',
      ],
      pasos: [
        {
          titulo: 'Aplica els intervals i opcions',
          detalle:
            'A Intervals selecciona Botiga (Des de / Fins a), Data, Client (amb lupa) i Albarà. A Opcions tria si vols veure Tots, Amb Prefactura o Sense Prefactura.',
        },
        {
          titulo: 'Consulta el llistat',
          detalle:
            'Prem Cercar per carregar els albarans pendents. Pots ordenar per qualsevol columna i fer servir les caixes de cerca sota cada capçalera per filtrar a l\'instant; prem Netejar filtres per restablir-los.',
        },
        {
          titulo: 'Obre el detall d\'un albarà',
          detalle:
            'Fes clic sobre qualsevol fila per obrir el detall de l\'albarà amb les seves dades i línies. Des d\'aquesta finestra pots prémer Veure / imprimir per previsualitzar-lo o imprimir-lo en format A4 o tiquet segons la configuració del lloc.',
        },
        {
          titulo: 'Previsualitza el llistat complet',
          detalle:
            'Prem Previsualitzar llistat a la barra superior per obtenir un document imprimible amb els albarans pendents del filtre actual.',
        },
      ],
      consejos: [
        'Aquesta pantalla és de consulta i control: per emetre les factures d\'aquests albarans has de fer servir Generació de factures o Generador de factures Manual.',
      ],
    },
    {
      id: 'facturacion-impresion',
      titulo: 'Impressió de factures, enviament per email i Factura-e (FACe)',
      resumen:
        'Com cercar factures emeses, imprimir-les en A4, enviar-les per correu electrònic, marcar-les com a impreses i descarregar l\'XML de Factura-e.',
      rutas: ['/facturacion/impresion'],
      etiquetas: [
        'impressió de factures',
        'reimprimir factura',
        'pdf',
        'email',
        'correu',
        'facturae',
        'factura-e',
        'face',
        'xml',
        'abonaments',
        'subjecte passiu',
      ],
      pasos: [
        {
          titulo: 'Filtra les factures que necessites',
          detalle:
            'A Opcions tria Estat (Pendents d\'Imprimir, Impreses o Totes), Tipus cobrament (Totes, Diferides crèdit / Est. G o Comptat Est. F), Tipus Factura (Totes, Factures F o Abonaments A), Facturació (Normal o Subjecte passiu), Canal (Impressora o Pendents email) i Clients. Completa els Intervals de Botiga, Data, Client i Factura i prem Cercar.',
        },
        {
          titulo: 'Personalitza rètols si és necessari',
          detalle:
            'Abans d\'imprimir pots emplenar Text a la factura i triar Idioma dels rètols (Segons el país, Espanyol, Francès o Anglès).',
        },
        {
          titulo: 'Selecciona i imprimeix o envia per correu',
          detalle:
            'Marca les factures a la taula i prem Imprimir. S\'obrirà la previsualització A4 (amb la plantilla configurada al lloc) i et preguntarà si vols enviar-les per email. En confirmar la impressió, la columna Imp. passa a Sí.',
        },
        {
          titulo: 'Marca com a impreses sense generar PDF',
          detalle:
            'Si ja vas lliurar les factures per un altre mitjà i només vols actualitzar el seu estat, selecciona-les i prem Marcar impresa.',
        },
        {
          titulo: 'Descarrega l\'XML de Factura-e (FACe)',
          detalle:
            'A les factures habilitades per a Factura-e apareix el botó XML a la columna FACe. Prem-lo per descarregar el fitxer XML sense signar i signar-lo externament abans de pujar-lo a FACe.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Reimprimir una factura de comptat ja impresa',
          escenario:
            'Un client et demana una còpia d\'una factura de comptat de la setmana passada.',
          resultado:
            'Poses Estat a Totes (o Impreses), Tipus cobrament a Comptat (Est. F), cerques per Client o núm. de Factura, marques la fila i prems Imprimir.',
        },
      ],
      consejos: [
        'Si tries Clients = Clients seleccionats, has d\'indicar Client Des de o Fins a abans de prémer Cercar.',
        'L\'opció Canal = Pendents email t\'ajuda a localitzar factures pendents d\'enviament per correu.',
        'Previsualitzar no canvia l\'estat de la columna Imp.; només es marca com a impresa en imprimir o en prémer Marcar impresa.',
      ],
    },
    {
      id: 'facturacion-recibos',
      titulo: 'Impressió de rebuts',
      resumen:
        'Com consultar i imprimir els rebuts generats a partir de les factures a crèdit.',
      rutas: ['/facturacion/recibos'],
      etiquetas: [
        'rebuts',
        'impressió de rebuts',
        'venciments',
        'efectes',
        'crèdit',
        'remesat',
        'liquidat',
      ],
      pasos: [
        {
          titulo: 'Filtra els rebuts a consultar',
          detalle:
            'Selecciona la Botiga, l\'Estat (Pendents, Liquidats o Tots), el rang de Venciment des de / Venciment fins a i, si vols, un Client (amb lupa) o núm. de Factura. Prem Cercar.',
        },
        {
          titulo: 'Revisa i acota la llista',
          detalle:
            'Comprova a la taula el Venciment, Factura, Rebut, Client, Raó social, Forma de pagament, Import i Estat (Pendent, Remesat o Liquidat). Pots filtrar per qualsevol de les columnes.',
        },
        {
          titulo: 'Selecciona i imprimeix els rebuts',
          detalle:
            'Marca els rebuts que vulguis emetre i prem Imprimir a la capçalera. S\'obrirà la finestra de previsualització A4 amb la plantilla de rebuts del lloc per confirmar la impressió.',
        },
      ],
      consejos: [
        'Permet les finestres emergents al navegador si la previsualització A4 no s\'obre en prémer Imprimir.',
        'El lloc ha de tenir configurada una plantilla de rebuts per poder generar la vista A4.',
      ],
    },
    {
      id: 'facturacion-diario',
      titulo: 'Diari de facturació',
      resumen:
        'Com consultar el llistat d\'auditoria de factures emeses amb desglossament de bases, IVA, recàrrec i IRPF, previsualitzar-lo o exportar-lo a Excel.',
      rutas: ['/facturacion/diario'],
      etiquetas: [
        'diari de facturació',
        'llistat factures',
        'auditoria',
        'iva',
        'base imposable',
        'irpf',
        'recàrrec',
        'exportar excel',
        'csv',
      ],
      pasos: [
        {
          titulo: 'Indica els intervals i opcions',
          detalle:
            'A Intervals selecciona Botiga (Des de / Fins a), Data, Client i Factura. A Opcions filtra per Tipus (Totes, Factures F o Abonaments A) i Estat (Tots, G — Diferida crèdit o F — Comptat).',
        },
        {
          titulo: 'Consulta el diari',
          detalle:
            'Prem Cercar per carregar l\'informe tabular amb cada factura i el seu desglossament d\'impostos (Base, % Iva, Iva, % Rec, Recàrrec, % IRPF, IRPF, Import, Cobrament i F.P.) més la fila de TOTAL GENERAL.',
        },
        {
          titulo: 'Previsualitza o exporta a Excel',
          detalle:
            'Prem Previsualitzar per obrir el diari tabular llest per imprimir, o Exportar Excel per descarregar el fitxer CSV amb el desglossament complet.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Quadre trimestral d\'IVA repercutit',
          escenario:
            'Necessites revisar totes les factures i abonaments emesos al trimestre i passar-los a full de càlcul.',
          resultado:
            'Selecciones el rang de dates del trimestre, deixes Tipus a Totes i Estat a Tots, prems Cercar per comprovar el TOTAL GENERAL i descarregues el fitxer amb Exportar Excel.',
        },
      ],
      consejos: [
        'Previsualitzar al Diari genera el llistat tabular d\'auditoria, no la reimpressió individual de factures (per a això fes servir Impressió de factures).',
      ],
    },
    {
      id: 'facturacion-retroceso',
      titulo: 'Retrocés / factura rectificativa (abonament)',
      resumen:
        'Com anul·lar una factura emesa generant un abonament rectificatiu (tipus A) sense esborrar la factura original ni provocar salts de numeració.',
      rutas: ['/facturacion/retroceso'],
      etiquetas: [
        'retrocés',
        'rectificativa',
        'abonament',
        'anul·lar factura',
        'desfer factura',
        'numeració',
      ],
      pasos: [
        {
          titulo: 'Identifica la factura a rectificar',
          detalle:
            'Selecciona Tipus (Factura F), tria la Botiga i introdueix a Núm. factura o albarà el número de la factura F o el d\'un albarà ja facturat. Prem Consultar.',
        },
        {
          titulo: 'Revisa la vista prèvia i els avisos',
          detalle:
            'Comprova les dades del client, l\'import, els albarans associats i l\'import negatiu de l\'abonament A que es crearà. Revisa si apareix algun avís comptable o de bloqueig que impedeixi rectificar-la.',
        },
        {
          titulo: 'Confirma la rectificativa',
          detalle:
            'Si la factura es pot retrocedir, prem Confirmar rectificativa i accepta la confirmació. El sistema crea l\'abonament (A), conserva la factura original i manté els albarans enllaçats a ella.',
        },
        {
          titulo: 'Accedeix al resultat',
          detalle:
            'Després de crear-se l\'abonament, pots prémer Rectificar una altra, Veure diari per comprovar l\'apunt al diari o Anar a impressió per imprimir o enviar l\'abonament.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Anul·lar una factura emesa amb import erroni',
          escenario:
            'Es va emetre la factura F-26000440 amb un error i necessites anul·lar-la correctament sense perdre la correlació numèrica.',
          resultado:
            'Introdueixes 26000440 a Núm. factura o albarà, prems Consultar, verifiques l\'abonament previst i prems Confirmar rectificativa; queda creat l\'abonament A corresponent i la factura F original es conserva.',
        },
      ],
      consejos: [
        'La factura original mai no s\'esborra i els albarans de la factura no s\'alliberen per evitar salts de numeració.',
        'Si només recordes el número d\'albarà, pots escriure\'l igualment: la pantalla resoldrà a quina factura pertany.',
      ],
    },
    {
      id: 'facturacion-contabilidad',
      titulo: 'Traspàs comptable de factures i tiquets',
      resumen:
        'Com traspassar factures emeses a comptabilitat (llibre d\'emeses, assentaments i efectes de cobrament) i recuperar tiquets de caixes tancades pendents de traspàs.',
      rutas: ['/facturacion/contabilidad'],
      etiquetas: [
        'traspàs comptable',
        'comptabilitat',
        'assentaments',
        'efectes de cobrament',
        'llibre emeses',
        'tiquets pendents',
        'caixes tancades',
        'caixes obertes',
      ],
      pasos: [
        {
          titulo: 'Selecciona l\'empresa i el rang de dates',
          detalle:
            'Al panell esquerre, indica l\'Empresa (pots fer servir la lupa), el Tipus (Tots, Factures o Abonaments) i l\'interval Des de / Fins a. Prem Cercar per llistar les factures pendents de traspassar.',
        },
        {
          titulo: 'Revisa tiquets de caixes tancades sense traspassar',
          detalle:
            'Al bloc superior Tiquets de caixes tancades sense traspassar, prem Simular per comprovar si existeixen sessions tancades pendents de comptabilitzar per a aquesta botiga i període. Revisa si hi ha avisos de tiquets en caixes obertes o errors per sessió.',
        },
        {
          titulo: 'Traspassa els tiquets pendents si escau',
          detalle:
            'Si la simulació detecta sessions tancades pendents i la botiga té comptabilitat pròpia activada, prem Traspassar tiquets per comptabilitzar-los.',
        },
        {
          titulo: 'Selecciona i traspassa les factures',
          detalle:
            'A la taula inferior marca les factures a comptabilitzar (pots fer servir els filtres de columna per acotar-les), revisa el comptador i l\'Import seleccionat i prem Traspassar. Confirma l\'avís per generar el llibre d\'emeses, els assentaments comptables i els efectes de cobrament.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comptabilitzar les factures de la setmana',
          escenario:
            'Vols passar a comptabilitat totes les factures i abonaments emesos aquesta setmana a la teva botiga.',
          resultado:
            'Indiques la teva Empresa i les dates Des de / Fins a de la setmana, prems Cercar, marques totes les factures de la taula i prems Traspassar; el sistema informa del total de factures, assentaments i efectes creats.',
        },
      ],
      consejos: [
        'Si el simulador avisa de tiquets en caixes obertes, has de tancar primer aquestes caixes des d\'Arqueig abans de poder traspassar-los.',
        'Si una botiga no té comptabilitat pròpia activada, el botó Traspassar tiquets romandrà deshabilitat i es mostrarà l\'avís corresponent.',
        'En tancar caixa a Arqueig els tiquets es traspassen automàticament quan la botiga té comptabilitat activa; el bloc superior serveix per recuperar sessions que van quedar pendents.',
      ],
    },
    {
      id: 'facturacion-sii',
      titulo: 'SII: generació i validació d\'XML de factures emeses',
      resumen:
        'Com revisar les factures emeses d\'una empresa i període, corregir errors de validació, generar l\'XML del SII i descarregar el lot del mes o un registre individual.',
      rutas: ['/facturacion/sii'],
      etiquetas: [
        'sii',
        'aeat',
        'hisenda',
        'xml',
        'factures emeses',
        'validació',
        'lot sii',
      ],
      pasos: [
        {
          titulo: 'Tria empresa, exercici i període',
          detalle:
            'A Empresa i període selecciona una sola Empresa, l\'Exercici i el Mes (o Tot l\'any per a consulta). Marca Regenerar també les ja generades només si necessites refer XML ja creats. Prem Cercar.',
        },
        {
          titulo: 'Comprova el titular i les validacions',
          detalle:
            'Revisa el requadre de Titular (nom, NIF i possibles errors) i la taula Factures pendents de generar. La columna Comprovació indica Correcta a les vàlides o detalla els errors que impedeixen generar l\'XML.',
        },
        {
          titulo: 'Genera i valida l\'XML',
          detalle:
            'Marca les factures vàlides que vulguis preparar (o no en marquis cap per incloure totes les vàlides) i prem Generar XML (o Generar XML de totes les vàlides). Confirma l\'avís per generar i validar l\'XML contra l\'esquema oficial de l\'AEAT.',
        },
        {
          titulo: 'Descarrega l\'XML del mes o per factura',
          detalle:
            'Per descarregar el lot complet, assegura\'t de tenir un Mes concret seleccionat i prem Descarregar XML del mes. A Registre de factures preparades també pots descarregar el fitxer individual de cada factura amb el seu botó XML.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar el lot mensual del SII',
          escenario:
            'En acabar el mes vols generar el fitxer XML de factures emeses de la teva empresa per revisar-lo abans de presentar-lo.',
          resultado:
            'Tries la teva Empresa, l\'Exercici i el Mes, prems Cercar, verifiques que no hi hagi errors a Titular ni a les factures, prems Generar XML de totes les vàlides i després Descarregar XML del mes.',
        },
      ],
      consejos: [
        'Aquesta pantalla només genera i valida l\'XML contra l\'esquema oficial de l\'AEAT: no envia res a l\'AEAT. Que una factura figuri com a XML generat no significa que estigui presentada a Hisenda.',
        'Si el titular té errors (per exemple, manca de NIF), el botó de generació romandrà deshabilitat fins que es corregeixin les dades de l\'empresa.',
        'Cada lot del SII correspon a un únic mes: amb Mes = Tot l\'any no podràs fer servir Descarregar XML del mes.',
      ],
    },
  ],
}
