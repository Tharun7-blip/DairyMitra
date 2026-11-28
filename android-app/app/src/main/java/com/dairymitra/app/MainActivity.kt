package com.dairymitra.app

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.net.Uri
import android.os.Bundle
import android.provider.Settings
import android.util.Base64
import android.util.Log
import android.view.View
import android.webkit.JavascriptInterface
import android.webkit.PermissionRequest
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import androidx.exifinterface.media.ExifInterface
import java.io.ByteArrayOutputStream
import java.io.File
import java.io.InputStream

/**
 * DairyMitra Main Android Activity
 *
 * Hosts the mobile-first DairyMitra WebView with:
 * - Native CameraX integration (DairyMitraNative.openCamera()).
 * - Modern Android Photo Picker (DairyMitraNative.openGallery()).
 * - First-time native camera permission popup with settings recovery.
 * - Robust Base64 image transfer to existing web OCR upload workflow.
 * - Full backward compatibility with desktop browsers and HTML5 file pickers.
 */
class MainActivity : ComponentActivity() {

    private var dairyWebView: WebView? = null
    private var waitingForSettingsPermissionCheck = false
    private var fileUploadCallback: ValueCallback<Array<Uri>>? = null

    // Target DairyMitra local XAMPP LAN URL or live server
    private val websiteUrl = "http://192.168.1.111/DairyMitra/web/login.html"
    private val trustedHost = "192.168.1.111"

    companion object {
        private const val TAG = "DairyMitraMain"
    }

    // 1. Native CameraX Launcher
    private val cameraActivityLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            val imagePath = result.data?.getStringExtra(CameraActivity.EXTRA_IMAGE_PATH)
            val uri = result.data?.data ?: (if (imagePath != null) Uri.fromFile(File(imagePath)) else null)
            if (uri != null) {
                processAndSendImage(uri, "camera_slip.jpg")
            } else {
                Toast.makeText(this, "Could not load captured slip photo", Toast.LENGTH_SHORT).show()
            }
        }
    }

    // 2. Android Photo Picker Launcher (Modern, privacy-preserving, no broad storage permissions)
    private val photoPickerLauncher = registerForActivityResult(
        ActivityResultContracts.PickVisualMedia()
    ) { uri ->
        if (uri != null) {
            processAndSendImage(uri, "gallery_slip.jpg")
        }
    }

    // 3. Fallback HTML5 File Chooser Launcher (<input type="file">)
    private val fileChooserLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            val uris = WebChromeClient.FileChooserParams.parseResult(result.resultCode, result.data)
            fileUploadCallback?.onReceiveValue(uris)
        } else {
            fileUploadCallback?.onReceiveValue(null)
        }
        fileUploadCallback = null
    }

    // 4. Native Runtime Camera Permission Launcher
    private val cameraPermissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        if (granted) {
            waitingForSettingsPermissionCheck = false
            launchCameraActivity()
        } else {
            handleCameraPermissionDenied()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        setContent {
            val webView = remember {
                createWebView()
            }

            BackHandler {
                if (webView.canGoBack()) {
                    webView.goBack()
                } else {
                    finish()
                }
            }

            AndroidView(
                factory = { webView },
                modifier = Modifier.fillMaxSize()
            )
        }
    }

    override fun onResume() {
        super.onResume()

        // If user was prompted to go to App Settings, check if they enabled permission
        if (waitingForSettingsPermissionCheck) {
            val isGranted = ContextCompat.checkSelfPermission(
                this,
                Manifest.permission.CAMERA
            ) == PackageManager.PERMISSION_GRANTED

            if (isGranted) {
                waitingForSettingsPermissionCheck = false
                Toast.makeText(this, "Camera permission enabled!", Toast.LENGTH_SHORT).show()
                launchCameraActivity()
            }
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun createWebView(): WebView {
        return WebView(this).apply {
            settings.javaScriptEnabled = true
            settings.domStorageEnabled = true
            settings.databaseEnabled = true
            settings.allowFileAccess = true
            settings.allowContentAccess = true
            settings.mediaPlaybackRequiresUserGesture = false
            settings.cacheMode = WebSettings.LOAD_NO_CACHE
            clearCache(true)

            // Mobile viewport & zoom guard
            settings.useWideViewPort = true
            settings.loadWithOverviewMode = true
            settings.setSupportZoom(false)
            settings.builtInZoomControls = false
            settings.displayZoomControls = false

            // Hardware acceleration
            setLayerType(View.LAYER_TYPE_HARDWARE, null)

            // Inject safe native JavaScript bridge
            addJavascriptInterface(DairyMitraNativeBridge(), "DairyMitraNative")

            webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                    val url = request.url
                    // Keep DairyMitra local LAN pages inside the WebView
                    if (url.host == trustedHost || url.host == "localhost" || url.host == "10.0.2.2") {
                        return false
                    }
                    return false
                }

                override fun onReceivedError(view: WebView?, errorCode: Int, description: String?, failingUrl: String?) {
                    Log.w(TAG, "WebView error: $description on $failingUrl")
                }
            }

            webChromeClient = object : WebChromeClient() {
                // Handle HTML5 getUserMedia permission grant if ever requested
                override fun onPermissionRequest(request: PermissionRequest) {
                    runOnUiThread {
                        if (request.origin.host == trustedHost || request.origin.host == "localhost") {
                            val resources = request.resources
                            if (resources.contains(PermissionRequest.RESOURCE_VIDEO_CAPTURE)) {
                                request.grant(arrayOf(PermissionRequest.RESOURCE_VIDEO_CAPTURE))
                                return@runOnUiThread
                            }
                        }
                        request.deny()
                    }
                }

                // Handle HTML5 <input type="file"> file choosing
                override fun onShowFileChooser(
                    webView: WebView?,
                    filePathCallback: ValueCallback<Array<Uri>>?,
                    fileChooserParams: FileChooserParams?
                ): Boolean {
                    fileUploadCallback?.onReceiveValue(null)
                    fileUploadCallback = filePathCallback

                    val intent = fileChooserParams?.createIntent() ?: Intent(Intent.ACTION_GET_CONTENT).apply {
                        type = "image/*"
                        addCategory(Intent.CATEGORY_OPENABLE)
                    }

                    try {
                        fileChooserLauncher.launch(intent)
                    } catch (e: Exception) {
                        fileUploadCallback?.onReceiveValue(null)
                        fileUploadCallback = null
                        return false
                    }
                    return true
                }
            }

            loadUrl(websiteUrl)
            dairyWebView = this
        }
    }

    /**
     * Native JavaScript Interface exposed to the DairyMitra web client.
     */
    inner class DairyMitraNativeBridge {

        @JavascriptInterface
        fun openCamera() {
            runOnUiThread {
                requestCameraAndLaunch()
            }
        }

        @JavascriptInterface
        fun openGallery() {
            runOnUiThread {
                launchGalleryPicker()
            }
        }

        @JavascriptInterface
        fun isNativeApp(): Boolean {
            return true
        }

        @JavascriptInterface
        fun getAppVersion(): String {
            return "1.0.0-native-camerax"
        }
    }

    /**
     * Checks camera permission with first-time rationale popup and auto-launch.
     */
    private fun requestCameraAndLaunch() {
        val hasPermission = ContextCompat.checkSelfPermission(
            this,
            Manifest.permission.CAMERA
        ) == PackageManager.PERMISSION_GRANTED

        if (hasPermission) {
            launchCameraActivity()
            return
        }

        // Show friendly rationale if previously denied once
        if (ActivityCompat.shouldShowRequestPermissionRationale(this, Manifest.permission.CAMERA)) {
            AlertDialog.Builder(this)
                .setTitle("Camera Permission Needed")
                .setMessage("DairyMitra needs access to your camera to photograph milk slips for automatic OCR scanning.")
                .setPositiveButton("Allow Access") { _, _ ->
                    cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
                }
                .setNegativeButton("Cancel", null)
                .show()
        } else {
            // First time requesting permission: launch direct system dialog
            cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
        }
    }

    private fun handleCameraPermissionDenied() {
        val isPermanentlyDenied = !ActivityCompat.shouldShowRequestPermissionRationale(
            this,
            Manifest.permission.CAMERA
        )

        if (isPermanentlyDenied) {
            waitingForSettingsPermissionCheck = true
            AlertDialog.Builder(this)
                .setTitle("Camera Permission Disabled")
                .setMessage("Camera access was disabled. To photograph milk slips, please enable Camera permission in App Settings.")
                .setPositiveButton("Open App Settings") { _, _ ->
                    val intent = Intent(
                        Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                        Uri.fromParts("package", packageName, null)
                    )
                    startActivity(intent)
                }
                .setNegativeButton("Cancel") { _, _ ->
                    waitingForSettingsPermissionCheck = false
                }
                .show()
        } else {
            Toast.makeText(
                this,
                "Camera permission denied. You can also upload slips using Gallery.",
                Toast.LENGTH_LONG
            ).show()
        }
    }

    private fun launchCameraActivity() {
        val intent = Intent(this, CameraActivity::class.java)
        cameraActivityLauncher.launch(intent)
    }

    private fun launchGalleryPicker() {
        try {
            photoPickerLauncher.launch(
                PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)
            )
        } catch (e: Exception) {
            Log.e(TAG, "Photo picker launch error", e)
            Toast.makeText(this, "Could not open photo gallery", Toast.LENGTH_SHORT).show()
        }
    }

    /**
     * Reads image from Uri, corrects EXIF orientation, rescales to max 2048px,
     * encodes to JPEG Base64, and safely dispatches to the web application.
     */
    private fun processAndSendImage(uri: Uri, filename: String) {
        Thread {
            try {
                val inputStream: InputStream? = contentResolver.openInputStream(uri)
                if (inputStream == null) {
                    runOnUiThread {
                        Toast.makeText(this, "Failed to read selected image", Toast.LENGTH_SHORT).show()
                    }
                    return@Thread
                }

                // Decode bounds and orientation
                val tempFile = File(cacheDir, "temp_process_${System.currentTimeMillis()}.jpg")
                tempFile.outputStream().use { out ->
                    inputStream.copyTo(out)
                }
                inputStream.close()

                val exif = ExifInterface(tempFile.absolutePath)
                val orientation = exif.getAttributeInt(
                    ExifInterface.TAG_ORIENTATION,
                    ExifInterface.ORIENTATION_NORMAL
                )

                // Decode original bitmap
                val originalBitmap = BitmapFactory.decodeFile(tempFile.absolutePath)
                tempFile.delete()

                if (originalBitmap == null) {
                    runOnUiThread {
                        Toast.makeText(this, "Invalid milk slip image format", Toast.LENGTH_SHORT).show()
                    }
                    return@Thread
                }

                // Rotate bitmap if needed based on EXIF
                val matrix = Matrix()
                when (orientation) {
                    ExifInterface.ORIENTATION_ROTATE_90 -> matrix.postRotate(90f)
                    ExifInterface.ORIENTATION_ROTATE_180 -> matrix.postRotate(180f)
                    ExifInterface.ORIENTATION_ROTATE_270 -> matrix.postRotate(270f)
                }

                // Downscale if image is excessively large (> 2048px) to prevent memory pressure
                val maxDimension = 2048
                val width = originalBitmap.width
                val height = originalBitmap.height
                if (width > maxDimension || height > maxDimension) {
                    val scale = maxDimension.toFloat() / Math.max(width, height)
                    matrix.postScale(scale, scale)
                }

                val finalBitmap = Bitmap.createBitmap(
                    originalBitmap,
                    0,
                    0,
                    width,
                    height,
                    matrix,
                    true
                )

                // Compress to JPEG (92% quality ensures crisp OCR text while remaining under 2MB)
                val outputStream = ByteArrayOutputStream()
                finalBitmap.compress(Bitmap.CompressFormat.JPEG, 92, outputStream)
                val imageBytes = outputStream.toByteArray()
                outputStream.close()

                val base64Data = "data:image/jpeg;base64," + Base64.encodeToString(imageBytes, Base64.NO_WRAP)

                // Dispatch to WebView via DairyMitraNativeBridge
                runOnUiThread {
                    dispatchImageToWebView(base64Data, "image/jpeg", filename)
                }

            } catch (e: Exception) {
                Log.e(TAG, "Error processing milk slip image", e)
                runOnUiThread {
                    Toast.makeText(this, "Error processing slip image: ${e.message}", Toast.LENGTH_SHORT).show()
                }
            }
        }.start()
    }

    private fun dispatchImageToWebView(base64Data: String, mimeType: String, filename: String) {
        val script = """
            (function() {
                if (window.DairyMitraNativeBridge && typeof window.DairyMitraNativeBridge.onImageCaptured === 'function') {
                    window.DairyMitraNativeBridge.onImageCaptured('$base64Data', '$mimeType', '$filename');
                } else if (typeof window.onNativeSlipCaptured === 'function') {
                    window.onNativeSlipCaptured('$base64Data', '$mimeType', '$filename');
                } else {
                    console.warn('DairyMitraNativeBridge not yet registered in page.');
                }
            })();
        """.trimIndent()

        dairyWebView?.evaluateJavascript(script) { result ->
            Log.d(TAG, "Image dispatched to WebView, result: $result")
        }
    }

    override fun onDestroy() {
        dairyWebView?.apply {
            stopLoading()
            loadUrl("about:blank")
            destroy()
        }
        dairyWebView = null
        super.onDestroy()
    }
}
