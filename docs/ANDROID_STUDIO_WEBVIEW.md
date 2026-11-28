# DairyMitra — Android Studio Native CameraX, Photo Picker & WebView Wrapper Guide

This documentation provides the complete, production-ready implementation guide for DairyMitra on Android, featuring:
- **Native CameraX Viewfinder (`CameraActivity.kt`)**: Bypasses browser `getUserMedia` secure-context limitations over local XAMPP HTTP LAN (`http://192.168.1.111`).
- **Vivo & OEM Device Compatibility**: Uses `PreviewView.ImplementationMode.COMPATIBLE` (TextureView) to eliminate black camera preview screens on Vivo and MediaTek/Snapdragon devices.
- **Native Runtime Permissions**: First-time runtime `CAMERA` permission request popup with user explanation, denial handling, permanent denial detection, and automatic re-check upon returning from App Settings.
- **Modern Photo Picker**: Privacy-preserving image selection via `ActivityResultContracts.PickVisualMedia` without broad storage permissions.
- **Bi-Directional JavaScript Bridge (`DairyMitraNative`)**: Seamless transfer of captured/selected JPEG images as Base64 data into the existing DairyMitra web OCR upload workflow.

---

## 1. Project Location & Architecture

* **Android Studio Project Path**: `C:\Users\THARUN S\AndroidStudioProjects\DairyMitra`
* **Local Web Server**: `http://192.168.1.111/DairyMitra/web/login.html` (XAMPP on LAN)
* **API Base URL**: `http://192.168.1.111/DairyMitra/backend/public/api/v1`

---

## 2. Configuration & Dependencies

### `gradle/libs.versions.toml`
```toml
[versions]
agp = "9.3.3"
coreKtx = "1.19.0"
junit = "4.13.2"
junitVersion = "1.3.0"
espressoCore = "3.7.0"
lifecycleRuntimeKtx = "2.11.0"
activityCompose = "1.13.0"
kotlin = "2.2.10"
composeBom = "2026.02.01"
camerax = "1.4.1"
exifinterface = "1.3.7"

[libraries]
androidx-core-ktx = { group = "androidx.core", name = "core-ktx", version.ref = "coreKtx" }
junit = { group = "junit", name = "junit", version.ref = "junit" }
androidx-junit = { group = "androidx.test.ext", name = "junit", version.ref = "junitVersion" }
androidx-espresso-core = { group = "androidx.test.espresso", name = "espresso-core", version.ref = "espressoCore" }
androidx-lifecycle-runtime-ktx = { group = "androidx.lifecycle", name = "lifecycle-runtime-ktx", version.ref = "lifecycleRuntimeKtx" }
androidx-activity-compose = { group = "androidx.activity", name = "activity-compose", version.ref = "activityCompose" }
androidx-compose-bom = { group = "androidx.compose", name = "compose-bom", version.ref = "composeBom" }
androidx-compose-ui = { group = "androidx.compose.ui", name = "ui" }
androidx-compose-ui-graphics = { group = "androidx.compose.ui", name = "ui-graphics" }
androidx-compose-ui-tooling = { group = "androidx.compose.ui", name = "ui-tooling" }
androidx-compose-ui-tooling-preview = { group = "androidx.compose.ui", name = "ui-tooling-preview" }
androidx-compose-ui-test-manifest = { group = "androidx.compose.ui", name = "ui-test-manifest" }
androidx-compose-ui-test-junit4 = { group = "androidx.compose.ui", name = "ui-test-junit4" }
androidx-compose-material3 = { group = "androidx.compose.material3", name = "material3" }

# CameraX dependencies for live native viewfinder & slip scanning
androidx-camera-core = { group = "androidx.camera", name = "camera-core", version.ref = "camerax" }
androidx-camera-camera2 = { group = "androidx.camera", name = "camera-camera2", version.ref = "camerax" }
androidx-camera-lifecycle = { group = "androidx.camera", name = "camera-lifecycle", version.ref = "camerax" }
androidx-camera-view = { group = "androidx.camera", name = "camera-view", version.ref = "camerax" }
androidx-exifinterface = { group = "androidx.exifinterface", name = "exifinterface", version.ref = "exifinterface" }

[plugins]
android-application = { id = "com.android.application", version.ref = "agp" }
kotlin-compose = { id = "org.jetbrains.kotlin.plugin.compose", version.ref = "kotlin" }
```

### `app/build.gradle.kts`
```kotlin
plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.compose)
}

android {
    namespace = "com.dairymitra.app"
    compileSdk {
        version = release(37)
    }

    defaultConfig {
        applicationId = "com.dairymitra.app"
        minSdk = 23
        targetSdk = 37
        versionCode = 1
        versionName = "1.0"

        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    buildTypes {
        release {
            optimization {
                enable = false
            }
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_11
        targetCompatibility = JavaVersion.VERSION_11
    }
    buildFeatures {
        compose = true
        viewBinding = true
    }
}

dependencies {
    implementation(platform(libs.androidx.compose.bom))
    implementation(libs.androidx.activity.compose)
    implementation(libs.androidx.compose.material3)
    implementation(libs.androidx.compose.ui)
    implementation(libs.androidx.compose.ui.graphics)
    implementation(libs.androidx.compose.ui.tooling.preview)
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.lifecycle.runtime.ktx)

    // CameraX dependencies for live native camera viewfinder & slip scanning
    implementation(libs.androidx.camera.core)
    implementation(libs.androidx.camera.camera2)
    implementation(libs.androidx.camera.lifecycle)
    implementation(libs.androidx.camera.view)
    implementation(libs.androidx.exifinterface)

    testImplementation(libs.junit)
    androidTestImplementation(platform(libs.androidx.compose.bom))
    androidTestImplementation(libs.androidx.compose.ui.test.junit4)
    androidTestImplementation(libs.androidx.espresso.core)
    androidTestImplementation(libs.androidx.junit)
    debugImplementation(libs.androidx.compose.ui.test.manifest)
    debugImplementation(libs.androidx.compose.ui.tooling)
}
```

### `app/src/main/AndroidManifest.xml`
```xml
<?xml version="1.0" encoding="utf-8"?>
<manifest xmlns:android="http://schemas.android.com/apk/res/android"
    xmlns:tools="http://schemas.android.com/tools">

    <!-- Network Access for XAMPP LAN and Live Web API -->
    <uses-permission android:name="android.permission.INTERNET" />
    <uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />

    <!-- Camera Access for Live Native Milk Slip Scanning -->
    <uses-permission android:name="android.permission.CAMERA" />
    <uses-feature
        android:name="android.hardware.camera"
        android:required="false" />
    <uses-feature
        android:name="android.hardware.camera.autofocus"
        android:required="false" />

    <application
        android:allowBackup="true"
        android:usesCleartextTraffic="true"
        android:hardwareAccelerated="true"
        android:dataExtractionRules="@xml/data_extraction_rules"
        android:fullBackupContent="@xml/backup_rules"
        android:icon="@mipmap/ic_launcher"
        android:label="@string/app_name"
        android:roundIcon="@mipmap/ic_launcher_round"
        android:supportsRtl="true"
        android:theme="@style/Theme.DairyMitra">

        <activity
            android:name=".MainActivity"
            android:exported="true"
            android:label="@string/app_name"
            android:theme="@style/Theme.DairyMitra"
            android:windowSoftInputMode="adjustResize"
            android:configChanges="orientation|screenSize|keyboardHidden">
            <intent-filter>
                <action android:name="android.intent.action.MAIN" />
                <category android:name="android.intent.category.LAUNCHER" />
            </intent-filter>
        </activity>

        <!-- Native CameraX Viewfinder & Milk Slip Capture Activity -->
        <activity
            android:name=".CameraActivity"
            android:exported="false"
            android:screenOrientation="portrait"
            android:theme="@style/Theme.DairyMitra"
            android:configChanges="orientation|screenSize" />

    </application>

</manifest>
```

---

## 3. Native-to-JavaScript Image Transfer Flow

```
+--------------------------------------------------------------------+
| Farmer taps "Camera Viewfinder" in web/milk-records.html          |
+--------------------------------------------------------------------+
                                  |
                                  v
+--------------------------------------------------------------------+
| JavaScript calls: window.DairyMitraNative.openCamera()            |
+--------------------------------------------------------------------+
                                  |
                                  v
+--------------------------------------------------------------------+
| Kotlin checks ContextCompat.checkSelfPermission(Manifest.CAMERA)     |
|   - If first time: Native Android Permission Dialog appears        |
|   - If permanently denied: "Open App Settings" dialog opens         |
|   - If allowed: CameraActivity.kt launches immediately            |
+--------------------------------------------------------------------+
                                  |
                                  v
+--------------------------------------------------------------------+
| CameraActivity (CameraX TextureView COMPATIBLE Mode)               |
|   - Live rear camera preview with green milk slip framing box      |
|   - User aligns slip and taps capture                              |
|   - Instant still preview: "Retake Photo" or "✓ Use This Slip"    |
+--------------------------------------------------------------------+
                                  |
                                  v
+--------------------------------------------------------------------+
| On "✓ Use This Slip":                                              |
|   1. Saves high-res JPEG to cacheDir                               |
|   2. Corrects EXIF rotation                                        |
|   3. Downscales if > 2048px (keeps file < 2MB for fast OCR)        |
|   4. Encodes to Base64 data URL                                    |
+--------------------------------------------------------------------+
                                  |
                                  v
+--------------------------------------------------------------------+
| evaluateJavascript:                                                |
| window.DairyMitraNativeBridge.onImageCaptured(base64, mime, name)  |
+--------------------------------------------------------------------+
                                  |
                                  v
+--------------------------------------------------------------------+
| JavaScript (web/assets/js/milk.js):                                |
|   1. Decodes Base64 to Blob & File object                          |
|   2. Shows captured slip preview in Milk Records                   |
|   3. Farmer clicks "Scan This Photo with OCR"                      |
|   4. Submits directly to existing PHP POST /api/v1/slips/ocr       |
+--------------------------------------------------------------------+
```

---

## 4. Build and Installation Instructions

### Option A: Build and Run via Android Studio
1. Open Android Studio.
2. Open project: `C:\Users\THARUN S\AndroidStudioProjects\DairyMitra`.
3. Connect your Vivo phone via USB with **USB Debugging** enabled (Developer Options).
4. Select your device in the top toolbar dropdown.
5. Click the green **Run (▶)** button or press `Shift + F10`.

### Option B: Build via Command Line
```cmd
cd /d "C:\Users\THARUN S\AndroidStudioProjects\DairyMitra"
set JAVA_HOME=C:\Program Files\Android\Android Studio\jbr
set PATH=%JAVA_HOME%\bin;%PATH%
gradlew.bat assembleDebug
```
The output APK will be generated at:
`C:\Users\THARUN S\AndroidStudioProjects\DairyMitra\app\build\outputs\apk\debug\app-debug.apk`

To install directly to a connected device via ADB:
```cmd
adb install -r "app\build\outputs\apk\debug\app-debug.apk"
```
