plugins {
    id("com.android.application")
}

// Firma: la llave NO está en el repo (D:\palla-firma, copia en el VPS /root/archivos/palla/firma). Sin ella: solo debug.
val firma = file((project.findProperty("palla.firma") as String?) ?: "D:/palla-firma")

android {
    namespace = "company.casaviva.palla"
    compileSdk = 36

    defaultConfig {
        applicationId = "company.casaviva.palla"
        minSdk = 24
        targetSdk = 36
        versionCode = 8
        versionName = "2.1" // 3-dic noche: una sola Pa'llá (abre /palla/inicio/), iconos vectoriales. Antes, 2.0: 3-dic: firma nueva + Pa'llá 3.14.178. Antes, 1.4: 1-nov: aviso fijo solo disponible, una línea y «Desconectarme». Antes, 1.3: 29-oct noche: 🟢 Disponible / ⚪ No disponible (desconectado se apaga del todo; se apaga sola a su hora). Antes, 1.2: la bocina se calla con volumen, encendido, «Silenciar», tocando o quitando el aviso; 30 s como mucho; si otro coge la carrera, se calla sola
    }

    signingConfigs {
        create("release") {
            if (file("$firma/palla-release.jks").exists()) {
                storeFile = file("$firma/palla-release.jks")
                storePassword = file("$firma/clave.txt").readText().trim()
                keyAlias = "palla"
                keyPassword = file("$firma/clave.txt").readText().trim()
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = signingConfigs.getByName("release")
        }
    }

    // 10-nov (Ernesto): dos apps del mismo código. «mensajero» = la Pa'llá 1.4 de los mensajeros de Casa Viva, SIN cambios
    // (mismo applicationId, versión y web /palla/). «chofer» = «Pa'llá Chofer» de Pa'llá transporte: abre /palla/chofer/,
    // suena con la bocina de siempre aunque la pantalla esté apagada y manda su posición en segundo plano.
    flavorDimensions += "app"
    productFlavors {
        create("mensajero") {
            dimension = "app"
            manifestPlaceholders["linkPrefix"] = "/palla"
            buildConfigField("boolean", "CHOFER", "false")
            buildConfigField("String", "HOME", "\"https://casaviva.company/palla/\"")
            buildConfigField("String", "START", "\"https://casaviva.company/palla/inicio/?app=mensajero\"") // 2.1: el icono abre «¿Qué quieres hacer hoy?»
        }
        create("chofer") {
            dimension = "app"
            applicationId = "company.casaviva.palla.chofer"
            versionCode = 4
            versionName = "2.1" // 3-dic noche: una sola Pa'llá + iconos vectoriales. Antes, 2.0: 3-dic: firma nueva + avisos de Reparto
            manifestPlaceholders["linkPrefix"] = "/palla/chofer"
            buildConfigField("boolean", "CHOFER", "true")
            buildConfigField("String", "HOME", "\"https://casaviva.company/palla/chofer/\"")
            buildConfigField("String", "START", "\"https://casaviva.company/palla/inicio/?app=chofer\"")
        }
    }

    buildFeatures { buildConfig = true }

    // 2.0 (3-dic, Ernesto): la web se abre en Chrome a pantalla completa (Trusted Web Activity): la misma sesión que Chrome.
    // Si el teléfono no tiene un Chrome que lo soporte, sigue el WebView de siempre (con el puente window.PallaApp).
    dependencies {
        implementation("com.google.androidbrowserhelper:androidbrowserhelper:2.8.0")
    }

    // Sin la revisión «lint» al compilar: baja cientos de MB y en este ordenador se corta la descarga.
    lint { checkReleaseBuilds = false }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}
