import type { CapituloManual } from '../types'

export const capituloVentasTpv: CapituloManual = {
  id: 'ventas-tpv',
  numero: '3',
  titulo: 'Vendes i TPV',
  descripcion:
    'Operativa diària de caixa, cobraments, fidelització, reimpressió, consulta ràpida, albarans, comandes, arqueigs, vals, encàrrecs i anàlisi ABC.',
  guias: [
    {
      id: 'tpv-venta-cobro',
      titulo: 'TPV: venda ràpida, cobrament, fidelització i funcions de caixa',
      resumen:
        'Flux complet de venda al terminal punt de venda: alta de línies amb teclat tàctil o lector, client, cobrament amb efectiu, targeta o vals, fidelització i utilitats de caixa.',
      rutas: ['/tpv'],
      etiquetas: [
        'tpv',
        'caixa',
        'venda ràpida',
        'tiquet',
        'cobrar',
        'datàfon',
        'targeta',
        'efectiu',
        'canvi',
        'pagament partit',
        'reimprimir',
        'fidelització',
        'punts',
        'club',
        'val regal',
        'abonament',
        'devolució',
        'tiquet a factura',
        'espera',
        'calaix',
        'configurar botons',
      ],
      pasos: [
        {
          titulo: 'Obrir una venda i afegir articles',
          detalle:
            'Prem NOVA VENDA (si no hi ha ja una VENDA OBERTA). Afegeix articles tocant les tecles de grups i productes del teclat tàctil (usa ◄ ENRERE o la icona d\'inici per tornar de grup), passant la pistola pel camp CODI / DESCRIPCIÓ o prement CERCAR o TECLAT. Si l\'article té complements obligatoris o opcionals, el teclat et guiarà amb SEGÜENT ► i SORTIDA.',
        },
        {
          titulo: 'Ajustar quantitats, preus, descomptes i notes',
          detalle:
            'Abans de prémer un article pots marcar la QUANTITAT al teclat numèric. Sobre qualsevol línia seleccionada del panell esquerre usa QUANT +, QUANT −, PREU, DTE., DESCRIPCIÓ, NOTA o ESBORRAR LÍNIA. Prem VEURE TIQUET per revisar el tiquet complet en pantalla o ANUL·LAR VENDA per cancel·lar el tiquet obert.',
        },
        {
          titulo: 'Identificar el client (opcional)',
          detalle:
            'Prem CLIENT per assignar un client habitual en lloc de la venda ràpida. Si el client té carpeta compartida configurada apareixerà el botó CARPETA. Quan hi ha client identificat i connexió activa, en cobrar el TPV comprova automàticament si disposa de vals de fidelització, punts bescanviables o saldo/vals del club (i ofereix l\'alta al club si escau).',
        },
        {
          titulo: 'Cobrar, pagar a mitges, usar vals o cobrar en datàfon',
          detalle:
            'Prem COBRAR. Selecciona el tipus de document (TIQUET, PRESSUPOST, FACTURA o ALBARÀ si el client és de crèdit) i la FORMA DE PAGAMENT. Pots prémer EXACTE o teclejar l\'import lliurat per calcular el canvi; si escrius un import menor que el total s\'activa el pagament partit i tries la SEGONA FORMA DE PAGAMENT. Si pagues amb val, introdueix el Nº VAL i prem Comprovar (si falta diferència, tria la forma de pagament restant). Amb forma de pagament associada a datàfon integrat, en prémer COBRAR I FINALITZAR l\'import s\'envia al pinpad.',
        },
        {
          titulo: 'Imprimir, enviar per correu i reimprimir tiquets',
          detalle:
            'Després de tancar el cobrament pots imprimir o enviar el document per correu des de la finestra VENDA FINALITZADA, o usar el botó REIMPRIMIR de la barra de confirmació per treure de nou l\'últim tiquet. Des d\'ALTRES FUNCIONS → CONSULTA TIQUETS pots cercar tiquets, factures, albarans, pressupostos o tiquets sense connexió (OFF-) per veure\'ls, prémer REPETIR VENDA o obrir IMPRIMIR / EMAIL.',
        },
        {
          titulo: 'Usar ALTRES FUNCIONS a caixa',
          detalle:
            'Obre ALTRES FUNCIONS per: desar o recuperar vendes amb TIQUET EN ESPERA i RECUPERAR TIQUET EN ESPERA; tramitar devolucions amb ABONAMENT (i tornar al pinpad indicant AUT i els 4 últims dígits CLR del tiquet original si es va pagar amb datàfon); emetre un VAL REGAL; convertir un tiquet cobrat amb TIQUET A FACTURA; obrir el calaix amb OBRIR CALAIX; o personalitzar el teclat tàctil amb CONFIGURAR BOTONS i NOU TECLAT.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Cobrament partit amb val de fidelització i targeta',
          escenario:
            'Un client habitual fa una compra de 45,00 €, disposa d\'un val de fidelització de 5,00 € i vol pagar 20,00 € en efectiu i la resta amb targeta.',
          resultado:
            'En prémer COBRAR, selecciona la forma d\'efectiu, escriu 20 al teclat numèric i tria targeta com a SEGONA FORMA DE PAGAMENT. En prémer COBRAR I FINALITZAR, accepta l\'avís del val de fidelització de 5,00 €; es cobra la resta al datàfon i s\'emet el tiquet amb el descompte aplicat.',
        },
        {
          titulo: 'Posar una venda en espera per atendre el client següent',
          escenario:
            'El client s\'oblida un producte a la botiga amb 6 línies ja passades al tiquet.',
          resultado:
            'Prem ALTRES FUNCIONS → TIQUET EN ESPERA per alliberar la caixa, cobra al client següent i després entra a ALTRES FUNCIONS → RECUPERAR TIQUET EN ESPERA per reprendre la venda desada.',
        },
      ],
      consejos: [
        'Sense connexió a internet no es pot cobrar amb el datàfon integrat ni aplicar descomptes de fidelització o club; els tiquets generats sense connexió porten numeració provisional OFF- i es poden consultar després des de CONSULTA TIQUETS.',
        'Si faràs una devolució amb targeta en datàfon, tingues a mà el resguard original per introduir el codi AUT i els 4 últims dígits (CLR) quan ho sol·liciti l\'assistent.',
        'Per entrar a CONFIGURAR BOTONS o emetre un VAL REGAL necessites tenir permís d\'edició al TPV.',
      ],
    },
    {
      id: 'tpv-consulta-rapida',
      titulo: 'TPV: consulta ràpida d\'articles i clients',
      resumen:
        'Cerca ràpida de preus d\'articles per tarifa i dades de clients des del TPV, operativa tant amb connexió al servidor com amb les dades locals del lloc.',
      rutas: ['/tpv/consulta'],
      etiquetas: [
        'tpv',
        'consulta',
        'sense connexió',
        'offline',
        'preus',
        'tarifa',
        'articles',
        'clients',
        'ean',
        'nif',
      ],
      pasos: [
        {
          titulo: 'Triar la pestanya de consulta',
          detalle:
            'Selecciona la pestanya Articles per consultar referències, famílies, IVA i preus, o la pestanya Clients per cercar fitxes per codi, nom, NIF, població, telèfon i tarifa assignada.',
        },
        {
          titulo: 'Escriure el text de cerca',
          detalle:
            'Introdueix almenys 2 caràcters al cercador superior: codi, EAN o descripció a Articles; codi, nom, NIF o telèfon a Clients. Els resultats apareixen automàticament mentre escrius.',
        },
        {
          titulo: 'Canviar la tarifa de preus',
          detalle:
            'A la pestanya Articles pots canviar el selector Tarifa (d\'1 a 9) per comprovar a l\'instant el preu corresponent a cada tarifa. Els articles bloquejats es mostren atenuats al llistat.',
        },
        {
          titulo: 'Comprovar l\'origen de les dades',
          detalle:
            'Revisa l\'avís sota la capçalera: indica si estàs consultant Dades del servidor o Dades locals (amb data i hora de l\'última còpia del lloc quan treballes sense connexió).',
        },
      ],
      ejemplos: [
        {
          titulo: 'Consultar un preu de tarifa 2 durant un tall de xarxa',
          escenario:
            'Un client pregunta el preu d\'un article amb tarifa 2 mentre el lloc treballa sense connexió.',
          resultado:
            'Obre Consulta de clients i articles, deixa activa la pestanya Articles, canvia Tarifa a 2 i escaneja o tecleja l\'EAN. Veuràs el preu desat a l\'última còpia local del lloc.',
        },
      ],
      consejos: [
        'Si treballes sense connexió, tingues en compte que les dades locals corresponen a l\'última sincronització i poden no reflectir canvis de preus fets recentment al servidor.',
      ],
    },
    {
      id: 'ventas-listado-albaranes',
      titulo: 'Vendes: llistat, nova venda, fitxa i finalització',
      resumen:
        'Consulta i filtratge de documents de venda, creació d\'albarans, pressupostos, tiquets o factures des de gestió, abonaments i conversió de tiquet a factura.',
      rutas: ['/ventas', '/ventas/nuevo', '/ventas/:empresa/:tipo/:albaran'],
      etiquetas: [
        'vendes',
        'albarà',
        'albarans',
        'nova venda',
        'pressupost',
        'tiquet',
        'factura',
        'finalitzar',
        'tipificar',
        'a factura',
        'abonar',
        'comissions',
        'pagaments a compte',
        'codi de barres',
        'venda ràpida',
      ],
      pasos: [
        {
          titulo: 'Cercar vendes al llistat',
          detalle:
            'A Vendes usa el panell esquerre Cerca per filtrar per Codi de barres (lector botiga + albarà, que obre el document directament si pertany a la teva botiga), Botiga, Empresa creadora de la comanda, dates Des de/Fins a, Lloc (caixa/TPV), Venedor, Client, Tipus document (Albarà, Pressupost, Factura, Tiquet) i Estat (B, D, F, G). També pots escriure a la fila de filtres sota cada columna (Albarà, Client i Factura consulten a tota la base de dades), ordenar clicant la capçalera i prémer Netejar filtres.',
        },
        {
          titulo: 'Crear una venda en 3 passos',
          detalle:
            'Prem Nova venda (o Nou a la barra de la fitxa). Segueix l\'assistent: 1. Botiga, 2. Client (tria Cercar client, Nou client o Venda ràpida amb client ZZZZZZZZZ, on nom, NIF, telèfon i adreça es desen només al document) i 3. Articles.',
        },
        {
          titulo: 'Afegir línies, comissions i pagaments a compte',
          detalle:
            'Introdueix codis d\'article amb Retorn (o F4 per cercar), afegeix files amb + Línia, usa Ordenar per zona si les línies porten zona i tecleja NO al codi per a línies de comentari. Si escau, desplega Comissions del document per ajustar proveïdor o comissionistes, registra pagaments a compte a la capçalera i selecciona Lliurament (Recollida o Missatger) si el document porta sobre d\'encàrrec.',
        },
        {
          titulo: 'Finalitzar i tipificar el document',
          detalle:
            'Prem Desar per conservar l\'esborrany o Desar i finalitzar / Finalitzar per tipificar el document a la finestra Finalitzar document com a Albarà, Pressupost, Tiquet o Factura. Si correspon, indica un Avançament parcial, selecciona la Forma de pagament o cobra amb val usant Nº val i Comprovar.',
        },
        {
          titulo: 'Consultar, duplicar, imprimir, abonar o passar tiquet a factura',
          detalle:
            'Des d\'una venda oberta usa la barra superior per navegar (|<, <, >, >|), Modificar, Esborrar, Imprimir, duplicar el contingut en un albarà nou amb Una altra venda o generar una devolució amb Abonar. En un tiquet tancat, prem Modificar per completar client, NIF i raó social si falten i després A factura per crear el tiquet negatiu compensatori i la factura de comptat.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Passar un tiquet de caixa a factura de comptat',
          escenario:
            'Un client torna l\'endemà amb el seu tiquet i demana factura amb les seves dades fiscals.',
          resultado:
            'Cerca el tiquet a Vendes (per codi de barres o filtre Factura), obre\'l i prem A factura. Completa o selecciona client, NIF i raó social i confirma: es conserva el tiquet original, es crea un tiquet negatiu que el compensa i s\'emet la factura de comptat sense tornar a cobrar ni moure estoc.',
        },
      ],
      consejos: [
        'Per a clients de comptat (forma de pagament amb cobrament d\'arqueig) no es permet tancar com a albarà llevat de documents d\'encàrrec amb sobre; el sistema avisarà al diàleg Finalitzar document.',
        'Si el client no té NIF i raó social vàlids, només podràs finalitzar com a Tiquet o Pressupost fins completar les dades fiscals.',
        'En passar el lector de codi de barres a Vendes, si l\'albarà pertany a una altra botiga l\'app t\'avisarà en pantalla en lloc d\'obrir-lo per error.',
      ],
    },
    {
      id: 'ventas-pedidos-clientes',
      titulo: 'Comandes de clients: alta, peus, pagaments a compte i pas a albarà',
      resumen:
        'Gestió del cicle de comandes de clients: cerca, creació amb reserva de número, textos de peu reutilitzables, comissions, pagaments a compte i generació d\'albarans.',
      rutas: ['/ventas/pedidos', '/ventas/pedidos/nuevo', '/ventas/pedidos/:empresa/:pedido'],
      etiquetas: [
        'comandes',
        'comanda client',
        'nova comanda',
        'peus',
        'peus de pressupost',
        'observacions',
        'pagaments a compte',
        'a servir',
        'generar albarà',
        'tot pendent',
        'comissions',
        'csv',
      ],
      pasos: [
        {
          titulo: 'Filtrar comandes i exportar llistats',
          detalle:
            'A Comandes filtra per Botiga, dates Des de/Fins a, Lloc (caixa/TPV), Venedor, Client, Referència, Referència del client, Codi postal, Situació (Obert o Tancat) o marca la casella Pendents de servir. Prem Cercar, fes doble clic en una fila per obrir-la o usa Llistat i Comissions per descarregar les dades en CSV.',
        },
        {
          titulo: 'Crear una comanda reservant número',
          detalle:
            'Prem Nova comanda. Al pas 1. Botiga tria la botiga i prem Retorn o Reservar nº per assignar el número de comanda. A 2. Client prem Retorn o Cercar client i després passa a 3. Línies per introduir els articles.',
        },
        {
          titulo: 'Configurar capçalera, peus reutilitzables, comissions i pagaments a compte',
          detalle:
            'A la pestanya Dades completa observacions i gestiona textos de peu freqüents amb Desar peu (indicant un nom) i Eliminar. Un cop desada la comanda, afegeix lliuraments al panell de pagaments a compte per veure l\'import A compte i el Pendent cobrament. Si hi intervenen comissionistes, obre la pestanya Comissions per indicar proveïdor i import fix o fins a dos treballadors amb percentatge o import.',
        },
        {
          titulo: 'Editar línies i preparar les quantitats a servir',
          detalle:
            'En mode edició utilitza Nova línia, Ordenar per zona i Omplir a servir (o edita manualment la columna A servir a cada fila). També pots exportar el detall de la comanda amb Excel i desar els canvis amb Gravar comanda.',
        },
        {
          titulo: 'Generar l\'albarà de venda',
          detalle:
            'Amb la comanda desada i oberta, prem Generar albarà (o Albarà a la barra superior) per servir les quantitats indicades a la columna A servir, o prem Tot pendent per generar l\'albarà amb tot el que quedi per servir. Quan existeixi una venda generada veuràs l\'enllaç a Última venda.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Servir una comanda en dos lliuraments parcials',
          escenario:
            'Una comanda té 10 unitats sol·licitades, però avui només se\'n lliuren 4 i el client va deixar 100,00 € a compte.',
          resultado:
            'Anota 4 a la columna A servir, prem Gravar comanda i després Generar albarà. La comanda segueix OBERTA amb 6 unitats pendents; quan arribi la resta, prem Tot pendent per generar el segon albarà.',
        },
      ],
      consejos: [
        'Desa sempre la comanda abans de prémer Generar albarà; mentre estiguis en mode edició el botó de pas a albarà roman deshabilitat.',
        'Una comanda en estat TANCAT no permet generar nous albarans.',
      ],
    },
    {
      id: 'ventas-arqueo-caja',
      titulo: 'Arqueig de caixa i desglossament d\'arqueig',
      resumen:
        'Recompte de caixa per lloc i sessió, registre d\'entrades i sortides d\'efectiu, tancament amb fons inicial i consulta detallada o resumida del desglossament d\'arqueig.',
      rutas: ['/ventas/arqueo', '/ventas/arqueo/desglose'],
      etiquetas: [
        'arqueig',
        'tancament de caixa',
        'sessió',
        'entrat',
        'acumulat',
        'desquadrament',
        'entrada de caixa',
        'sortida de caixa',
        'fons inicial',
        'sortida a banc',
        'calaix',
        'desglossament d\'arqueig',
        'tèrmica',
      ],
      pasos: [
        {
          titulo: 'Consultar la sessió de caixa',
          detalle:
            'A Arqueig de caixa selecciona el Lloc (la Botiga arqueig es pren automàticament del lloc) i el número de Sessió, i prem Consultar. Veuràs l\'estat (Oberta, Oberta (arquejada) o Tancada), dates d\'inici i fi, caixer i comptadors de tiquets, factures, entrades i sortides.',
        },
        {
          titulo: 'Registrar entrades o sortides de caixa durant el torn',
          detalle:
            'Amb la sessió oberta prem Entrada de caixa per registrar una Entrada efectiu o un Val regal, o Sortida de caixa per anotar Pagaments o una Sortida d\'efectiu (imprimeix comprovant a la impressora de tiquets). També disposes d\'Obrir calaix per al calaix físic connectat a la impressora.',
        },
        {
          titulo: 'Introduir el recompte físic',
          detalle:
            'Prem Introduir arqueig (o Repetir arqueig si necessites corregir-lo abans del tancament) i tecleja l\'import real a la columna Entrat per a cada forma de pagament. Si uses calaix electrònic compatible (Cashlogy, PayDesk o OPOS), prem Llegir calaix. Revisa Acumulat (teòric), Entrat (recompte) i Diferència (Entrat − Acumulat) i prem Confirmar Entrat.',
        },
        {
          titulo: 'Tancar la sessió de caixa',
          detalle:
            'Prem Tancar sessió. Al diàleg Tancar sessió de caixa revisa el desquadrament d\'efectiu, tria la Forma de pagament efectiu i indica la Sortida a banc i la Sortida a següent sessió (fons inicial), que passarà automàticament com a entrada a la nova sessió.',
        },
        {
          titulo: 'Imprimir i exportar l\'arqueig o consultar el desglossament',
          detalle:
            'Des d\'Arqueig de caixa pots treure Imprimir pantalla, Informe PDF, Excel o Imprimir tèrmica. Per a auditoria detallada entra a Desglossament d\'arqueig, configura Opcions (Format Desglossat o Resumit, Subtotal per Data, Lloc, Sessió o Venedor, Reserves i Albarans) i Intervals (botiga, lloc, sessió, data, venedor, client, albarà i forma de pagament), prem Consultar i exporta amb Imprimir (tèrmica), PDF / A4 o Excel.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Tancament diari deixant fons per a l\'endemà',
          escenario:
            'En acabar la jornada l\'acumulat en efectiu és 650,00 €, el recompte físic coincideix i es deixen 150,00 € de canvi a caixa retirant 500,00 € per a banc.',
          resultado:
            'Prem Introduir arqueig, confirma 650,00 € en efectiu amb Confirmar Entrat i després prem Tancar sessió indicant 500,00 a Sortida a banc i 150,00 a Sortida a següent sessió (fons inicial). La següent sessió arrenca amb 150,00 € registrats com a entrada.',
        },
      ],
      consejos: [
        'Les formes de pagament que no compten per a arqueig apareixen atenuades i no se sumen als totals d\'Acumulat, Entrat ni Diferència.',
        'Les accions Introduir arqueig, Repetir arqueig, Entrada/Sortida de caixa i Tancar sessió depenen dels teus permisos al mòdul d\'arqueig i de l\'estat de la sessió.',
      ],
    },
    {
      id: 'ventas-situacion-control',
      titulo: 'Situació de vendes, cobraments i pagaments i diari d\'anul·lacions',
      resumen:
        'Pantalles de control i seguiment diari: totals ràpids de caixa per sessió o dates, llistat de moviments de cobrament i pagament i registre de línies anul·lades al TPV.',
      rutas: ['/ventas/situacion', '/ventas/cobros-pagos', '/ventas/anulaciones'],
      etiquetas: [
        'situació de vendes',
        'totals caixa',
        'efectiu',
        'cobraments i pagaments',
        'moviments',
        'anul·lacions',
        'diari d\'anul·lacions',
        'caixer',
        'motiu',
      ],
      pasos: [
        {
          titulo: 'Consultar la situació de vendes',
          detalle:
            'A Situació de vendes tria Cercar per Sessió o Dates, selecciona un Lloc concret o Tots i indica el número de Sessió o el rang Des de/Fins a. Prem Consultar per veure el resum de Tiquets, Factures, el primer Total, Albarans, el segon Total, l\'Efectiu acumulat i la taula de sessions o llocs.',
        },
        {
          titulo: 'Revisar el llistat de Cobraments i Pagaments',
          detalle:
            'A Cobraments i Pagaments filtra per Tipus (Tots, Cobrament o Pagament), Forma pagament, Lloc i dates Des de/Fins a i prem Cercar. La taula classifica els moviments segons la configuració de la forma de pagament (C = cobrament, P = pagament) i mostra import, data, lloc, empresa, tipus de document i albarà.',
        },
        {
          titulo: 'Auditar el Diari d\'anul·lacions',
          detalle:
            'A Diari d\'anul·lacions filtra per dates Des de/Fins a, codi de Caixer i Motiu i prem Cercar. Aquesta pantalla és de només consulta i mostra les línies anul·lades des del TPV amb data, article, quantitat, import, motiu, caixer, lloc, taula i sessió.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprovar la recaptació de tots els llocs en un cap de setmana',
          escenario:
            'Vols saber quants tiquets, factures i efectiu han sumat totes les caixes de divendres a diumenge.',
          resultado:
            'Obre Situació de vendes, canvia Cercar per a Dates, selecciona Lloc: Tots, fixa Des de i Fins a en aquestes dates i prem Consultar. Obtindràs els totals consolidats i el desglossament per cada sessió iniciada en aquell període.',
        },
      ],
      consejos: [
        'A Situació de vendes per dates se sumen les sessions que comencen dins del rang seleccionat (mostrant fins a les 300 més recents a la taula de detall).',
        'Si a Cobraments i Pagaments apareix l\'avís de límit de resultats, acota el rang de dates o selecciona un lloc o forma de pagament concrets.',
      ],
    },
    {
      id: 'ventas-vales-encargos',
      titulo: 'Liquidació de vals i seguiment d\'encàrrecs',
      resumen:
        'Control, reimpressió i liquidació per lot de vals pendents, i seguiment d\'encàrrecs generats en vendes amb etiquetes de sobre i transport.',
      rutas: ['/ventas/vales', '/ventas/encargos'],
      etiquetas: [
        'vals',
        'liquidació de vals',
        'val regal',
        'val compra',
        'fidelització',
        'saldo pendent',
        'encàrrecs',
        'sobre',
        'etiquetes',
        'transport',
        'lliurar',
      ],
      pasos: [
        {
          titulo: 'Cercar i reimprimir vals pendents',
          detalle:
            'A Liquidació de vals filtra per dates Des de/Fins a, Empresa i Client i prem Cercar. Es llisten únicament els vals pendents (regal, compra i fidelització). Prem Imprimir en una fila o marca diversos vals i usa Imprimir seleccionats per reimprimir-los a la impressora de tiquets del lloc amb el seu saldo pendent actual.',
        },
        {
          titulo: 'Liquidar vals per lot',
          detalle:
            'Marca les caselles dels vals pendents que vulguis donar per liquidats i prem Liquidar seleccionats. A la finestra Liquidar vals escriu el Motiu operador obligatori, revisa la Data liquidació i confirma.',
        },
        {
          titulo: 'Cercar encàrrecs i revisar-ne la situació',
          detalle:
            'A Seguiment d\'encàrrecs passa el lector per l\'etiqueta del sobre o escriu albarà, client o telèfon a Cercar, i filtra amb Tots, Pendents o Lliurats. Cada fila mostra el codi de barres, sobres, client, import, A compte, Pendent, tipus de treball (Revelatge o Impressió i Recollida o Missatger) i situació.',
        },
        {
          titulo: 'Obrir l\'albarà, reimprimir etiquetes o lliurar l\'encàrrec',
          detalle:
            'Usa els botons d\'acció de cada encàrrec: Albarà obre la venda associada per cobrar o revisar; Etiquetes permet seleccionar i reimprimir etiquetes de sobres; Lliurar marca l\'encàrrec com a lliurat al client després de confirmar; i Transport imprimeix l\'etiqueta d\'enviament quan la modalitat és Missatger i està pendent de lliurament.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Lliurar un encàrrec amb pagament pendent',
          escenario:
            'Un client acudeix a recollir el seu sobre de revelatge, que encara té import pendent de cobrament.',
          resultado:
            'Escaneja l\'etiqueta a Seguiment d\'encàrrecs, prem Albarà per finalitzar i cobrar el pendent a la venda, i torna a Seguiment d\'encàrrecs per prémer Lliurar i deixar-lo tancat.',
        },
      ],
      consejos: [
        'A Liquidació de vals no apareixen els moviments interns de caixa (I/S/P), només vals pendents de regal, compra i fidelització; els vals ja liquidats o caducats no es poden seleccionar.',
        'Si necessites reimprimir un val, assegura\'t que l\'equip té un lloc configurat amb impressora de tiquets.',
        'Els encàrrecs neixen sempre des d\'una venda amb articles marcats amb sobre; si escanejes a Seguiment d\'encàrrecs una etiqueta d\'una altra botiga, el sistema t\'avisarà que el sobre no pertany a aquesta botiga.',
      ],
    },
    {
      id: 'ventas-abc-analisis',
      titulo: 'ABC de vendes per dimensió',
      resumen:
        'Informes d\'anàlisi ABC de vendes agrupats per venedors, articles, famílies, clients, proveïdors, hores, dies de la setmana, setmanes i altres dimensions.',
      rutas: ['/ventas/abc', '/ventas/abc/:dimension', '/listados/abc-ventas', '/listados/abc-ventas/:dimension'],
      etiquetas: [
        'abc',
        'abc vendes',
        'anàlisi vendes',
        'rànquing',
        'marge',
        'venedors',
        'articles',
        'famílies',
        'clients',
        'hores',
        'setmanal',
        'dies de la setmana',
        'excel',
      ],
      pasos: [
        {
          titulo: 'Seleccionar la dimensió d\'anàlisi',
          detalle:
            'Accedeix a ABC de vendes i tria la dimensió que vulguis analitzar: Dies de la setmana, Setmanal, Hores, Macrofamílies, Famílies, Subfamílies, Articles, Agrupacions, Clients, Proveïdors, Seccions, Subseccions, Perfils o Venedor. Pots tornar al selector en qualsevol moment amb ← ABC de vendes.',
        },
        {
          titulo: 'Configurar opcions de càlcul i presentació',
          detalle:
            'Al bloc Opcions ajusta l\'Ordre, Divisa, IVA, Valor, Tipus venda i les opcions específiques de la dimensió triada (per exemple, Agrupació i Format en articles o clients, Interval i Gràfic per en hores, o Desglossament i Dia setmana en informes temporals).',
        },
        {
          titulo: 'Acotar els intervals de filtratge',
          detalle:
            'Omple els intervals Des de/Fins a disponibles per a aquella dimensió (dates de venda o facturació, botigues, articles, famílies, clients, venedors, llocs, sessions, tarifes o imports) i genera l\'informe.',
        },
        {
          titulo: 'Imprimir o exportar a Excel',
          detalle:
            'Quan l\'informe tingui dades, utilitza Excel (CSV) per descarregar-lo en full de càlcul o Imprimir per obtenir la versió imprimible.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Analitzar els articles amb major marge d\'una família l\'últim mes',
          escenario:
            'Vols identificar els articles més rendibles d\'una família concreta durant el mes passat.',
          resultado:
            'Entra a ABC de vendes → Articles, selecciona Ordre per marge, acota les dates Des de/Fins a i l\'interval de Família, genera l\'informe i exporta\'l amb Excel (CSV).',
        },
      ],
      consejos: [
        'Les rutes antigues /ventas/abc redirigeixen automàticament al hub de /listados/abc-ventas conservant la dimensió triada.',
        'Cada dimensió de l\'ABC de vendes té el seu propi permís de consulta; si no veus alguna opció, revisa els permisos del teu rol.',
      ],
    },
  ],
}
