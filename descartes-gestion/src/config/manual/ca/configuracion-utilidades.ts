import type { CapituloManual } from '../types'

export const capituloConfiguracionUtilidades: CapituloManual = {
  id: 'configuracion-utilidades',
  numero: '8',
  titulo: 'Configuració, Utilitats i Incidències',
  descripcion:
    'Preferències, plantilles de documents, connexió a la base de dades, datàfon, carpeta compartida, fidelització, correu SMTP, importació/exportació Excel, Factusol i resolució d\'incidències freqüents.',
  guias: [
    {
      id: 'configuracion-y-utilidades',
      titulo: 'Panell de configuració, idioma i color',
      resumen:
        'Accedeix a totes les pantalles de configuració del sistema i personalitza l\'idioma, el color de la barra de menú i les ajudes del teu usuari.',
      rutas: ['/configuracion', '/configuracion/preferencias'],
      etiquetas: [
        'configuracio',
        'preferencies',
        'idioma',
        'color',
        'tema',
        'barra de menu',
        'ajudes del menu',
        'catala',
        'castella',
        'angles',
      ],
      pasos: [
        {
          titulo: 'Obre el panell de Configuració',
          detalle:
            'Entra a Configuració per veure les targetes disponibles: Idioma i color, Albarans i factures, Tiquets, Etiquetes, Base de dades, Datàfon integrat, Carpeta compartida, Correu, Importació de dades i Fidelització. Les targetes marcades com a Pròximament (Impressores i perifèrics, Equip / lloc de treball) encara no estan actives.',
        },
        {
          titulo: 'Entra a Idioma i color',
          detalle:
            'Prem la targeta Idioma i color per obrir les teves preferències personals. Els canvis es desen al teu usuari i s\'apliquen a l\'instant.',
        },
        {
          titulo: 'Selecciona l\'idioma de la interfície',
          detalle:
            'Al bloc Idioma prem sobre Català, Castellano o English per canviar els textos de l\'aplicació.',
        },
        {
          titulo: 'Tria el color de la barra de menú',
          detalle:
            'A Color de la barra de menú selecciona un dels temes disponibles: Blau, Verd, Granat, Violeta, Ambre o Grafit.',
        },
        {
          titulo: 'Activa o desactiva les ajudes del menú',
          detalle:
            'Marca o desmarca la casella Ajudes del menú segons vulguis veure o ocultar les descripcions breus en passar el ratolí per les opcions del menú.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Diferenciar visualment dos usuaris o llocs de treball',
          escenario:
            'Un encarregat vol distingir ràpidament la seva sessió de gestió de la del caixer habitual.',
          resultado:
            'Entra a Configuració -> Idioma i color, selecciona el color Granat i la seva sessió canvia immediatament sense afectar la resta d\'usuaris.',
        },
      ],
      consejos: [
        'Les preferències d\'idioma, color i ajudes del menú es desen per usuari, no per equip.',
        'Des de qualsevol subpantalla de configuració pots tornar al panell principal prement «← Configuració».',
      ],
    },
    {
      id: 'configuracion-plantillas-documentos',
      titulo: 'Plantilles d\'albarans, factures, tiquets i etiquetes',
      resumen:
        'Dissenya, duplica, activa, importa i exporta les plantilles de documents A4, tiquets tèrmics de 80 mm i etiquetes d\'article o encàrrec per empresa.',
      rutas: [
        '/configuracion/documentos',
        '/configuracion/albaranes',
        '/configuracion/tickets',
        '/configuracion/etiquetas',
      ],
      etiquetas: [
        'plantilles',
        'documents',
        'albarans',
        'factures',
        'tiquets',
        'etiquetes',
        'etiqueta encarrec',
        'dissenyador',
        'esquelet base',
        'imprimir tiquet',
        'json',
      ],
      pasos: [
        {
          titulo: 'Tria l\'àmbit de plantilles',
          detalle:
            'Des de Configuració obre Albarans i factures (formats A4: Albarà, Factura comptat, Factura crèdit, Rectificativa, Pressupost, Comanda de compres, Albarà de compres, Comanda de client i Rebut), Tiquets (Tiquet 80 mm) o Etiquetes (Etiqueta d\'article i Etiqueta d\'encàrrec (sobre)).',
        },
        {
          titulo: 'Selecciona o crea una plantilla',
          detalle:
            'A la llista esquerra selecciona una plantilla existent o prem «＋ Nova plantilla» (o «Nova» a dalt). En crear-la tria el Tipus, el Disseny base si n\'hi ha diversos disponibles i, en etiquetes, la Mida en mil·límetres. També pots duplicar l\'actual amb «Desa com a…» sense sobreescriure l\'original.',
        },
        {
          titulo: 'Edita el disseny i comprova la vista prèvia',
          detalle:
            'Modifica Nom i Descripció i utilitza les pestanyes Disseny, Vista prèvia i JSON per ajustar blocs i comprovar el resultat. Quan hi hagi modificacions pendents veuràs l\'avís «Canvis sense desar».',
        },
        {
          titulo: 'Desa i activa la plantilla',
          detalle:
            'Prem «Desa» per actualitzar la plantilla al servidor de l\'empresa actual i «Activa» per marcar-la com a disseny predeterminat del seu tipus. Amb «Elimina» esborres la plantilla seleccionada prèvia confirmació.',
        },
        {
          titulo: 'Prova la impressió en tiquets de 80 mm',
          detalle:
            'A Configuració -> Tiquets, selecciona una impressora Windows al desplegable Impressora i prem «Prova tiquet» per enviar una impressió de prova a la tèrmica des de Descartes Electron.',
        },
        {
          titulo: 'Importa, exporta o restaura l\'esquelet base',
          detalle:
            'Utilitza «Exporta» per descarregar la plantilla actual en JSON i «Importa» per carregar un fitxer JSON a l\'empresa del lloc de treball (si el paquet porta una sola plantilla pots marcar «Activa després d\'importar»). Si apareix un avís de disseny base més recent, prem «Esquelet base» i després «Desa» per adoptar-lo.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Crear una nova etiqueta d\'article de 50x30 mm',
          escenario:
            'Necessites un format d\'etiqueta diferent per a una campanya sense perdre el disseny actual.',
          resultado:
            'Entres a Configuració -> Etiquetes, prems «Nova», tries Tipus «Etiqueta d\'article», Mida «50×30», poses un nom i prems «Crea». Ajustes els blocs a Disseny, deses i prems «Activa» si la vols deixar per defecte per a l\'empresa.',
        },
      ],
      consejos: [
        'Les plantilles es desen per empresa; és imprescindible tenir configurada l\'empresa del lloc de treball.',
        'Prémer «Esquelet base» i desar substitueix els ajustos personalitzats fets sobre aquella plantilla pel disseny estàndard.',
        'En etiquetes, «Activa» marca la plantilla predeterminada de l\'empresa; pots assignar-ne una d\'específica per lloc de treball a Llocs de treball -> Generals II -> Etiquetes article o Llocs de treball -> Impressores -> Etiquetes encàrrec.',
        'Per provar un tiquet tèrmic necessites executar Descartes Electron i triar una impressora real de Windows.',
      ],
    },
    {
      id: 'configuracion-base-datos',
      titulo: 'Connexió a la base de dades i instal·lacions',
      resumen:
        'Vincula el PC a una instal·lació o empresa concreta, configura la connexió SQL Server o MySQL i actualitza l\'estructura de taules quan calgui.',
      rutas: ['/configuracion/base-datos'],
      etiquetas: [
        'base de dades',
        'connexio',
        'instal·lacio',
        'sql server',
        'mysql',
        'servidor',
        'identificador',
        'clau',
        'esquema',
        'taules',
      ],
      pasos: [
        {
          titulo: 'Vincula aquest PC a la seva instal·lació',
          detalle:
            'Al bloc Aquest PC escriu l\'Identificador d\'aquest PC i la Clau de l\'empresa, i prem «Desa en aquest PC». Canviar aquest vincle només afecta l\'ordinador actual.',
        },
        {
          titulo: 'Configura el motor i el servidor',
          detalle:
            'Selecciona el Motor de la base (SQL Server o MySQL). Si tries SQL Server, indica també el Tipus de connexió (Servidor local / xarxa o Base de dades al núvol) i si vols marcar «Confia en el certificat del servidor».',
        },
        {
          titulo: 'Introdueix les credencials de la base de dades',
          detalle:
            'Omple el servidor o URL, el Nom de la base de dades, l\'usuari i la contrasenya. Si la connexió ja funcionava amb les mateixes dades, pots deixar la contrasenya buida per mantenir la desada al servidor (a XAMPP amb MySQL, root sol anar sense contrasenya).',
        },
        {
          titulo: 'Comprova la connexió i prepara les taules',
          detalle:
            'Prem «Comprova» per verificar l\'accés i revisar «Detall de connexió». Si falta actualitzar l\'estructura de taules o és la primera instal·lació, prem «Connecta i prepara»; en acabar una instal·lació nova es mostraran les credencials inicials i el botó «Ves al login».',
        },
        {
          titulo: 'Crea una instal·lació addicional si la necessites',
          detalle:
            'Per donar d\'alta una segona base al mateix servidor API, escriu un Identificador al bloc Nova instal·lació, omple les dades de connexió del formulari i prem «Crea instal·lació».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Actualitzar taules després d\'una actualització del programa',
          escenario:
            'En obrir Configuració -> Base de dades apareix l\'avís «Falten canvis de taules. Prem «Connecta i prepara».».',
          resultado:
            'Revisa que el servidor i la base de dades siguin els correctes i prem «Connecta i prepara». El sistema aplica els canvis d\'esquema pendents i confirma que la base de dades està preparada.',
        },
      ],
      consejos: [
        'Si «Aquest PC» no té identificador assignat, els botons «Comprova» i «Connecta i prepara» modifiquen la configuració general utilitzada pels equips sense identificador.',
        'En desar un nou vincle a «Aquest PC» es tanca la sessió actual i es recarrega l\'aplicació per entrar a l\'empresa triada.',
      ],
    },
    {
      id: 'configuracion-datafono',
      titulo: 'Datàfon integrat',
      resumen:
        'Configura el cobrament integrat amb datàfon Sermepa/Redsys TPV-PC o mitjançant DLL de comunicació a l\'equip actual de Descartes Electron.',
      rutas: ['/configuracion/datafono'],
      etiquetas: [
        'datafon',
        'tef',
        'redsys',
        'sermepa',
        'tpv-pc',
        'pinpad',
        'targeta',
        'dll',
        'port',
        'mode demo',
      ],
      pasos: [
        {
          titulo: 'Activa el datàfon i defineix el mode de treball',
          detalle:
            'Obre Configuració -> Datàfon integrat a Descartes Electron. Marca «Activa el cobrament mitjançant datàfon integrat» i, si faràs proves sense càrrec real, marca «Mode demo (TefDemo): no fa el càrrec real».',
        },
        {
          titulo: 'Configura els paràmetres de Comunicació',
          detalle:
            'Selecciona el Tipus de comunicació (TefCentro): 0 · BS, 1 · 4B, 2 · BS EMV, 3 · DRS, 4 · Clear One o 6 · Sermepa / Redsys TPV-PC. El camp Connector s\'omple automàticament. Completa Versió (TefVersion), Terminal TPV-PC (TefTerminal) i Temps màxim de resposta (30, 60, 120 o 180 segons).',
        },
        {
          titulo: 'Introdueix les credencials de Redsys o la ruta de la DLL',
          detalle:
            'Si utilitzes Sermepa / Redsys TPV-PC, omple Número de comerç (TefComercio) i Clau del TPV (TefClave). Si utilitzes un altre centre, indica la Ruta de la DLL de comunicació.',
        },
        {
          titulo: 'Omple les dades del Pinpad físic',
          detalle:
            'Indica Proveïdor, Marca, Model i Port (TefPuerto), amb el format sèrie o USB corresponent al terminal.',
        },
        {
          titulo: 'Comprova la connexió i desa',
          detalle:
            'Prem «Comprova connexió» per verificar que el datàfon respon correctament i després prem «Desa» per emmagatzemar la configuració en aquest equip.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Provar un terminal Redsys abans de passar a cobraments reals',
          escenario:
            'Has instal·lat un pinpad USB a caixa i vols verificar la comunicació sense cobrar a una targeta real.',
          resultado:
            'Actives el datàfon, marques «Mode demo (TefDemo)», introdueixes TefComercio, TefClave, TefTerminal i TefPuerto, prems «Comprova connexió» i deses. Quan tot respongui bé, desmarques el mode demo i tornes a desar.',
        },
      ],
      consejos: [
        'Aquesta pantalla només funciona a Descartes Electron; les dades es desen al JSON local del lloc de treball, per la qual cosa les has de configurar a cada PC amb datàfon.',
        'Per seguretat, la Clau del TPV no es torna a mostrar en recarregar la pantalla: deixa-la buida si no la vols modificar.',
        'Les adreces de producció i proves de Redsys són internes i canvien automàticament en activar o desactivar el mode demo.',
      ],
    },
    {
      id: 'configuracion-carpeta-compartida',
      titulo: 'Carpeta compartida en xarxa local',
      resumen:
        'Defineix una carpeta compartida en xarxa per a documents i imatges de tota la instal·lació i gestiona\'n els fitxers des de l\'explorador integrat.',
      rutas: ['/configuracion/carpeta-compartida'],
      etiquetas: [
        'carpeta compartida',
        'xarxa local',
        'unc',
        'documents',
        'imatges',
        'explorador',
        'fitxers',
        'pujar fitxers',
      ],
      pasos: [
        {
          titulo: 'Prepara la carpeta compartida a Windows',
          detalle:
            'Al PC amfitrió, comparteix una carpeta a Windows amb permís d\'escriptura per als llocs de treball de la xarxa local.',
        },
        {
          titulo: 'Indica la ruta de xarxa',
          detalle:
            'Obre Configuració -> Carpeta compartida des de Descartes Electron. Al PC amfitrió pots prémer «Tria carpeta d\'aquest PC…»; a la resta d\'equips escriu directament la ruta de xarxa UNC (per exemple, \\\\PC-CAIXA\\Descartes).',
        },
        {
          titulo: 'Prova l\'accés abans de desar',
          detalle:
            'Prem «Prova» per comprovar que l\'equip té accés de lectura i escriptura. El botó «Desa» només s\'habilita quan la ruta ha superat la prova.',
        },
        {
          titulo: 'Desa o retira la configuració',
          detalle:
            'Prem «Desa» per aplicar la ruta a tota la instal·lació. Si més endavant vols treure la carpeta compartida, esborra el text de la ruta i prem «Desa».',
        },
        {
          titulo: 'Gestiona fitxers des de l\'Explorador',
          detalle:
            'Un cop desada la ruta apareix el panell Explorador, on pots navegar per subcarpetes, prémer «Puja fitxers…», crear subcarpetes amb «Crea carpeta», obrir documents amb «Obre», esborrar elements amb «Elimina» i refrescar amb «Actualitza».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Compartir pressupostos i imatges entre caixa i oficina',
          escenario:
            'Vols que tant el PC de caixa com el d\'administració accedeixin a la mateixa carpeta de documents.',
          resultado:
            'Al PC amfitrió comparteixes la carpeta a Windows, la selecciones amb «Tria carpeta d\'aquest PC…», prems «Prova» i després «Desa». Tots dos equips veuen els mateixos fitxers a l\'Explorador.',
        },
      ],
      consejos: [
        'Aquesta pantalla només funciona a Descartes Electron al PC del lloc de treball.',
        'No utilitzis lletres d\'unitat mapejades com Z: perquè només existeixen en un equip; utilitza sempre rutes de xarxa UNC (\\\\EQUIP\\Carpeta).',
        'El botó «Elimina» només esborra una carpeta si està buida; els fitxers eliminats no es poden recuperar.',
      ],
    },
    {
      id: 'configuracion-fidelizacion',
      titulo: 'Fidelització: programes, exclusions i vals semestrals',
      resumen:
        'Tria el model de fidelització actiu de la botiga, exclou botigues o articles concrets i gestiona el càlcul de punts, club saldo o emissió de vals semestrals.',
      rutas: ['/configuracion/fidelizacion', '/mantenimiento/tipos-calculo-fidelizacion'],
      etiquetas: [
        'fidelitzacio',
        'punts',
        'val semestral',
        'club saldo',
        'exclusions',
        'promocions club',
        'emetre vals',
        'tipus de calcul',
      ],
      pasos: [
        {
          titulo: 'Selecciona el model actiu per a la teva botiga',
          detalle:
            'A Configuració -> Fidelització marca el cercle a la columna Usar del programa que vulguis aplicar a les vendes: Val semestral, Punts, saldo en euros o Club saldo.',
        },
        {
          titulo: 'Configura les botigues que no sumen punts',
          detalle:
            'A la taula de botigues marca la casella «No fa punts» en aquells locals que no hagin d\'acumular punts ni entrar al val semestral. Això no esborra el model seleccionat.',
        },
        {
          titulo: 'Ajusta el model Punts (1 / €)',
          detalle:
            'Si tries Punts, prem «Modifica» per editar el bloc Càlcul (% sobre la venda i Import mínim venda), el bloc Bescanvi (Múltiple de bescanvi i Valor de cada punt (€)) i l\'arbre d\'Articles exclosos. Revisa el bloc Resum i prem «Desa».',
        },
        {
          titulo: 'Configura i emet el Val semestral',
          detalle:
            'Si tries Val semestral, prem «Modifica» per ajustar % del val i Articles exclosos i desa. Per liquidar un període manualment, revisa Empresa, Des de i Fins a, prem «Previsualitza» per comprovar el llistat de clients i imports i després prem «Emet vals» (marca «Força si aquest període ja es va generar» només si necessites repetir un període ja liquidat).',
        },
        {
          titulo: 'Gestiona Club saldo, promocions i informe mensual',
          detalle:
            'Si utilitzes Club saldo, prem «Modifica exclusions» i «Desa» per a l\'arbre d\'articles exclosos. A «Promocions caixa» pots donar d\'alta promocions (Nom, %, Des de, Fins a i «Afegeix / desa») o esborrar-les amb «Elimina», i a «Informe mensual» prem «Actualitza mes actual» per veure socis nous, saldo generat, bescanviat i caducat.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Previsualitzar i emetre vals de final de semestre',
          escenario:
            'Treballes amb Val semestral al 3 % i vols revisar quant correspon a cada client abans de crear els vals.',
          resultado:
            'Comproves les dates Des de i Fins a del semestre, prems «Previsualitza» per revisar la taula de clients, punts i import de val, i quan tot quadra prems «Emet vals».',
        },
      ],
      consejos: [
        'El model Punts acumula a la fitxa del client i es bescanvia com a descompte directe en venda; no crea registres a la pantalla Vals. Només Val semestral genera vals de fidelització (tipus M).',
        'A l\'arbre d\'Articles exclosos, marcar un nivell superior exclou automàticament tot el que en penja.',
        'Els vals semestrals també es generen de manera automàtica una vegada en obrir el programa a la finestra d\'inici de gener i juliol.',
        'Per modificar la configuració necessites permís d\'edició en clients, i per prémer «Emet vals» necessites permís de creació en vals de vendes.',
      ],
    },
    {
      id: 'configuracion-correo',
      titulo: 'Correu SMTP per enviar documents',
      resumen:
        'Configura el compte de correu SMTP del teu usuari per enviar comandes, albarans i factures directament des de Descartes sense obrir cap altre programa.',
      rutas: ['/configuracion/correo'],
      etiquetas: [
        'correu',
        'email',
        'smtp',
        'ssl',
        'starttls',
        'port',
        'remitent',
        'copia',
        'enviar factures',
      ],
      pasos: [
        {
          titulo: 'Activa l\'ús del compte',
          detalle:
            'Obre Configuració -> Correu i marca la casella «Utilitza aquest compte en enviar factures i documents» a la secció Ús.',
        },
        {
          titulo: 'Omple les dades del Servidor',
          detalle:
            'Introdueix el Servidor SMTP, el Port (per exemple, 25, 465 o 587 segons el teu proveïdor) i marca SSL o STARTTLS si el teu servidor de correu ho requereix.',
        },
        {
          titulo: 'Completa les dades del Compte',
          detalle:
            'Escriu Usuari, Contrasenya, Nom del remitent, Email del remitent i, si vols rebre una còpia automàtica del que s\'envia, una adreça a Còpia (CC).',
        },
        {
          titulo: 'Prova l\'enviament i desa',
          detalle:
            'Prem «Prova enviament» a la barra superior per verificar que la connexió SMTP funciona i, quan confirmi l\'enviament, prem «Desa».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Configurar el correu corporatiu d\'administració',
          escenario:
            'Una persona d\'administració vol enviar factures en PDF des del seu propi compte corporatiu amb còpia al departament.',
          resultado:
            'Introdueix el seu servidor SMTP, port amb STARTTLS, usuari, contrasenya, email remitent i adreça de Còpia (CC), prem «Prova enviament» i desa.',
        },
      ],
      consejos: [
        'Cada usuari desa la seva pròpia configuració SMTP; els canvis aquí no afecten altres usuaris.',
        'La contrasenya no es torna a mostrar després de desar-la: deixa-la buida quan modifiquis altres camps si no la vols canviar.',
        'Si utilitzes el port 25 sense xifratge, deixa sense marcar tant SSL com STARTTLS.',
      ],
    },
    {
      id: 'configuracion-importacion',
      titulo: 'Importació massiva de dades des d\'Excel',
      resumen:
        'Carrega mestres d\'una empresa nova o taules completes d\'una migració des d\'un fitxer Excel .xlsx amb simulació prèvia obligatòria.',
      rutas: ['/configuracion/importacion'],
      etiquetas: [
        'importacio',
        'excel',
        'xlsx',
        'plantilla',
        'migracio',
        'simulacio',
        'carrega massiva',
        'csv',
        'informe errors',
      ],
      pasos: [
        {
          titulo: 'Descarrega la plantilla adequada',
          detalle:
            'A Configuració -> Importació de dades, bloc «1. Descarregar plantilla», prem «Plantilla per a empresa nova (.xlsx)» (mestres: impostos, formes de pagament, magatzems, botigues, venedors, llocs de treball, macrofamílies, famílies, subfamílies, proveïdors, articles, teclats TPV, clients i comptadors) o «Plantilla de migració (.xlsx)» (afegeix taules completes com vendes, factures amb Verifactu, estoc i codis de barres).',
        },
        {
          titulo: 'Omple l\'Excel respectant l\'estructura',
          detalle:
            'Consulta el full «Instruccions» del llibre descarregat. Les columnes marcades amb * són obligatòries i no s\'han de repetir codis ni valors únics dins del mateix full.',
        },
        {
          titulo: 'Puja el fitxer .xlsx i revisa la vista prèvia',
          detalle:
            'A «2. Pujar l\'Excel emplenat» selecciona el teu fitxer .xlsx. Veuràs el recompte de files llegides, avisos si falta permís en algun full i un desplegable amb la vista prèvia de les 5 primeres files per full.',
        },
        {
          titulo: 'Executa la simulació obligatòria',
          detalle:
            'A «3. Simular i importar» prem «Simula (no desa)». El sistema valida per lots sense escriure res i mostra la taula Resultat de la simulació (Full, Files, Es crearien, Omeses i Amb error).',
        },
        {
          titulo: 'Revisa errors i importa les dades',
          detalle:
            'Si apareixen errors o avisos, prem «Descarrega informe (CSV)» per revisar-los tots. Corregeix l\'Excel i repeteix la simulació, o prem «Importa» (o «Importa només les files correctes» si prefereixes carregar únicament les files vàlides).',
        },
      ],
      ejemplos: [
        {
          titulo: 'Alta inicial de catàleg i clients',
          escenario:
            'Posaràs en marxa una botiga nova amb 600 articles i 200 clients preparats a Excel.',
          resultado:
            'Descarregues «Plantilla per a empresa nova (.xlsx)», omples els fulls necessaris, puges el fitxer, prems «Simula (no desa)», corregeixes 3 codis duplicats detectats al CSV i finalment prems «Importa».',
        },
      ],
      consejos: [
        'Només s\'accepten fitxers .xlsx (no .xls ni .csv).',
        'El que ja existeix a la base de dades s\'omet i no es modifica; al full Comptadors només s\'actualitzen si el número de l\'Excel és superior.',
        'Si algun full no es processa, revisa l\'avís de permisos: necessites permís de creació al mòdul corresponent (o edició en botigues per a Comptadors).',
        'Les migracions amb taules completes s\'envien en lots i poden trigar diversos minuts; no tanquis la finestra mentre avança el progrés.',
      ],
    },
    {
      id: 'utilidades-excel',
      titulo: 'Utilitats Excel: catàleg d\'articles i teclat TPV',
      resumen:
        'Exporta a Excel el catàleg d\'articles o el disseny del teclat tàctil del TPV per editar-los massivament i torna\'ls a importar després de comprovar-los.',
      rutas: ['/utilidades', '/utilidades/catalogo-excel', '/utilidades/teclado-excel'],
      etiquetas: [
        'utilitats',
        'cataleg excel',
        'teclat excel',
        'exportar excel',
        'importar excel',
        'articles',
        'families',
        'teclat tpv',
        'tecles',
      ],
      pasos: [
        {
          titulo: 'Exporta el Catàleg en Excel',
          detalle:
            'A Utilitats -> Catàleg en Excel prem «Exporta a Excel» per descarregar un llibre .xlsx amb els fulls Macrofamílies, Famílies, Subfamílies i Articles.',
        },
        {
          titulo: 'Edita el catàleg respectant les regles',
          detalle:
            'Cada fila s\'identifica pel seu codi: si existeix es modifica i si no existeix es crea. Una cel·la buida no esborra el valor actual, les columnes amb capçalera grisa són informatives i s\'ignoren, les dates van en format AAAA-MM-DD i els camps Sí/No com SI o NO. No canviïs els noms de capçaleres ni de fulls.',
        },
        {
          titulo: 'Comprova i aplica la importació del catàleg',
          detalle:
            'Al bloc «2. Importar» tria el fitxer .xlsx (pots treure\'l amb «Treu»), prem «Comprova» i revisa la taula de Nous, Modificats i Errors. Si hi ha 0 errors, prem «Aplica importació» i confirma l\'avís.',
        },
        {
          titulo: 'Exporta i importa el Teclat en Excel',
          detalle:
            'A Utilitats -> Teclat en Excel selecciona «Tots els teclats» o un teclat concret al desplegable Teclat i prem «Exporta a Excel». El llibre inclou els fulls Tecles, Teclats i Instruccions.',
        },
        {
          titulo: 'Edita tecles i aplica-les després de comprovar',
          detalle:
            'Cada fila de Tecles identifica teclat, nivell i posició amb els tipus Article, Text, Grup, Família, Subfamília o Esborra (el que no sigui al llibre no es toca). Puja el .xlsx, prem «Comprova» i, si no hi ha errors, prem «Aplica importació».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Actualitzar preus d\'una família d\'articles des d\'Excel',
          escenario:
            'Vols apujar el preu de 150 articles i crear 10 referències noves d\'una sola vegada.',
          resultado:
            'Exportes el catàleg a Utilitats -> Catàleg en Excel, modifiques els preus de les files existents, afegeixes les 10 files noves al final, comproves amb «Comprova» i deses amb «Aplica importació».',
        },
      ],
      consejos: [
        'Si la comprovació detecta encara que sigui un sol error, no es desa cap canvi; corregeix les files indicades a l\'informe i torna a prémer «Comprova».',
        'Per importar el catàleg necessites permís d\'edició en articles; per importar el teclat necessites permís d\'edició en TPV.',
        'A Teclat en Excel, les tecles de tipus Família o Subfamília s\'actualitzen soles amb els productes del catàleg. Els complements de plats no s\'importen des d\'aquest llibre.',
      ],
    },
    {
      id: 'utilidades-factusol',
      titulo: 'Exportació de vendes per a Factusol',
      resumen:
        'Genera un fitxer ZIP amb FAC.xlsx i LFA.xlsx llest per importar vendes a Factusol, portant control de vendes ja exportades i lots anteriors.',
      rutas: ['/utilidades/factusol'],
      etiquetas: [
        'factusol',
        'utilitats',
        'exportar vendes',
        'zip',
        'fac.xlsx',
        'lfa.xlsx',
        'lots',
        'regenerar',
      ],
      pasos: [
        {
          titulo: 'Consulta el període i les vendes pendents',
          detalle:
            'A Utilitats -> Vendes per a Factusol indica les dates Des de i Fins a (opcionals) i prem «Actualitza» per veure les targetes Vendes, Exportades i Pendents amb el seu import.',
        },
        {
          titulo: 'Tria quines vendes incloure',
          detalle:
            'Al bloc Exportar selecciona «Només vendes no exportades» (recomanat per no duplicar vendes ja enviades) o «Totes les vendes del període» si necessites un fitxer complet.',
        },
        {
          titulo: 'Genera el ZIP per a Factusol',
          detalle:
            'Prem «Genera ZIP» per descarregar el fitxer comprimit amb FAC.xlsx (capçaleres) i LFA.xlsx (línies). Les vendes incloses queden marcades com a exportades i es registra un nou lot.',
        },
        {
          titulo: 'Consulta o regenera lots anteriors',
          detalle:
            'A «Lots generats» revisa l\'històric (Lot, Data, Usuari, Tipus, Període, Documents, Línies i Import). Si necessites tornar a descarregar un enviament anterior sense canviar l\'estat de les vendes, prem «Regenera» a la seva fila.',
        },
        {
          titulo: 'Importa els fitxers a Factusol',
          detalle:
            'Descomprimeix el ZIP en una carpeta; a Factusol entra a Utilitats › Importacions › Fitxers .XLSX, indica aquella carpeta, estableix Fila inicial 2 i activa Comprovar l\'estructura.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Exportació setmanal sense duplicar tiquets',
          escenario:
            'Cada dilluns envies a Factusol les vendes de la setmana anterior i dimecres necessites repetir el mateix fitxer perquè es va esborrar per error.',
          resultado:
            'Dilluns generes el ZIP amb «Només vendes no exportades». Dimecres entres a Lots generats i prems «Regenera» al lot de dilluns per obtenir exactament el mateix ZIP sense alterar l\'estat de les vendes.',
        },
      ],
      consejos: [
        'Tots els clients s\'envien amb el codi 1 als fitxers generats per a Factusol.',
        'Si la data Des de és posterior a Fins a, el botó «Genera ZIP» es desactiva i apareix un avís d\'error.',
      ],
    },
    {
      id: 'incidencias-frecuentes',
      titulo: 'Manual d\'ajuda i resolució d\'incidències freqüents',
      resumen:
        'Com utilitzar el manual d\'ajuda integrat i solucions verificades per als avisos més habituals de connexió, sessió, restaurant, NIF i tancament de caixa.',
      rutas: ['/ayuda'],
      etiquetas: [
        'incidencies',
        'errors',
        'problemes',
        'ajuda',
        'manual',
        'api',
        'sense connexio',
        'offline',
        'sessio',
        'restaurant',
        'nif',
        'arqueig',
        'tancament',
        'sense permis',
      ],
      pasos: [
        {
          titulo: 'Utilitza el Manual d\'ajuda integrat',
          detalle:
            'A Ajuda escriu paraules clau al cercador superior per filtrar guies, prem «Ves a l\'ajuda de la teva pantalla» si has arribat des d\'una altra vista, utilitza «Obre pantalla →» per saltar al mòdul corresponent o prem «Imprimeix / PDF (aquesta guia)» / «Imprimeix / PDF (manual complet)» per desar en PDF.',
        },
        {
          titulo: 'Avís: «No s\'ha pogut contactar amb l\'API. Comproveu que Apache (XAMPP) estigui en marxa.» o «No hi ha connexió amb el servidor»',
          detalle:
            'Causa: l\'equip no arriba al servidor API (sense internet, fallada de xarxa local o servei Apache aturat). Solució: comprova la xarxa de l\'equip i, si treballes amb servidor local XAMPP, verifica que Apache estigui iniciat abans de tornar-ho a provar.',
        },
        {
          titulo: 'Mode sense connexió («SENSE CONNEXIÓ — Treballant en mode local. Només TPV en efectiu i consultes.»)',
          detalle:
            'A Descartes Electron, si es talla la xarxa i el lloc de treball té dades locals descarregades (i la botiga no utilitza TicketBAI), pots continuar cobrant al TPV en efectiu o tancant albarans de crèdit amb número provisional (OFF-…). Quan torni la xarxa les vendes s\'envien soles; si alguna falla o apareix «Torneu a iniciar sessió per enviar-les.», prem «Vendes pendents» a la banda superior per utilitzar «Reintenta», «Reintenta totes» o «Exporta».',
        },
        {
          titulo: 'Avís: «La sessió és d\'una altra instal·lació. Torneu a entrar.»',
          detalle:
            'Causa: la sessió activa del servidor correspon a un altre identificador d\'empresa/instal·lació diferent del configurat en aquest equip. Solució: tanca sessió i torna a entrar amb el teu usuari, o comprova l\'identificador a Configuració -> Base de dades.',
        },
        {
          titulo: 'Avís: «Les funcions de restaurant no estan activades en aquesta botiga»',
          detalle:
            'Causa: la botiga seleccionada no té habilitat el mòdul de restaurant. Solució: entra a Manteniment -> Botigues, obre la fitxa de la botiga i activa la casella de restaurant.',
        },
        {
          titulo: 'Avís groc al NIF del client',
          detalle:
            'Causa: a la fitxa de client es valida el dígit de control de NIF, NIE i CIF («NIF amb lletra de control incorrecta…», «CIF amb dígit de control incorrecte…» o format no vàlid). Solució: corregeix el possible error tipogràfic; l\'avís no bloqueja desar altres canvis de la fitxa. Tingues en compte que si un altre client actiu té el mateix NIF veuràs «NIF duplicat», i per emetre factures sí que s\'exigeix un NIF vàlid i raó social.',
        },
        {
          titulo: 'Bloquejos en arquejar o tancar caixa i opcions «Sense permís»',
          detalle:
            'Si en tancar caixa apareix «Cal arquejar la sessió abans de tancar-la», introdueix primer l\'arqueig. Si surt «Sessió sense moviments. Confirmeu el tancament amb forzar=true si voleu continuar.», marca la casella «Força tancament (sessió sense moviments)» que apareixerà al formulari i prem «Confirma tancament». Si veus «Sessió ja arquejada: no es permeten entrades/sortides fins al tancament», tanca la sessió o repeteix l\'arqueig si tens permís. Per a opcions desactivades amb «Sense permís», demana a un administrador que revisi els permisos del teu rol.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Tall d\'internet a meitat del torn de caixa',
          escenario:
            'Cau el router de la botiga i apareix l\'avís «S\'ha perdut la connexió amb el servidor» amb la banda vermella «SENSE CONNEXIÓ».',
          resultado:
            'Prems «Ves al TPV» i continues venent en efectiu amb tiquets provisionals OFF-. En restablir-se el router, la banda blava «Connexió recuperada. Enviant vendes» sincronitza les vendes automàticament; si alguna queda amb error, la reintentes des de «Vendes pendents».',
        },
      ],
      consejos: [
        'Si una botiga utilitza TicketBAI veuràs l\'avís «Aquesta botiga utilitza TicketBAI: no es pot vendre sense connexió.» i hauràs d\'esperar a recuperar la xarxa per cobrar.',
        'Si al modal de tall apareix «El rellotge d\'aquest equip no coincideix amb el del servidor. Reviseu la data i l\'hora.», corregeix l\'hora de Windows abans de continuar venent.',
        'En mode sense connexió no estan disponibles el datàfon del mateix equip, vals, fidelització, tiquets en espera ni els menús de gestió que no estiguin a la còpia local.',
      ],
    },
  ],
}
