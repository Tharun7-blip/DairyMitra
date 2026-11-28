package com.dairymitra.app

import android.Manifest
import android.app.Activity
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.BitmapFactory
import android.net.Uri
import android.os.Bundle
import android.util.Log
import android.view.View
import android.widget.Button
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.camera.core.Camera
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageCapture
import androidx.camera.core.ImageCaptureException
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.core.content.ContextCompat
import java.io.File
import java.util.concurrent.ExecutorService
import java.util.concurrent.Executors

/**
 * DairyMitra Native CameraX Activity
 *
 * Provides a dedicated, high-performance camera viewfinder for photographing milk slips.
 * - Uses TextureView (COMPATIBLE) mode to eliminate black-screen bugs on Vivo and OEM Android devices.
 * - Defaults to rear camera with slip framing guide.
 * - Supports flash mode toggle (Auto / On / Off).
 * - Provides live capture, instant still-photo review, Retake, and Use Photo confirmation.
 * - Cleanly binds to activity lifecycle and releases camera hardware upon exit.
 */
class CameraActivity : ComponentActivity() {

    private lateinit var viewFinder: PreviewView
    private lateinit var ivCapturedPreview: ImageView
    private lateinit var overlayFrameGuide: View
    private lateinit var liveControlsBar: View
    private lateinit var reviewControlsBar: View
    private lateinit var btnCancel: TextView
    private lateinit var btnFlash: TextView
    private lateinit var btnSwitchCamera: TextView
    private lateinit var btnCapture: FrameLayout
    private lateinit var btnRetake: Button
    private lateinit var btnUsePhoto: Button
    private lateinit var pbLoading: ProgressBar

    private var cameraProvider: ProcessCameraProvider? = null
    private var camera: Camera? = null
    private var imageCapture: ImageCapture? = null
    private var cameraSelector = CameraSelector.DEFAULT_BACK_CAMERA
    private lateinit var cameraExecutor: ExecutorService

    private var capturedFile: File? = null
    private var flashModeIndex = 0 // 0: Auto, 1: On, 2: Off

    companion object {
        private const val TAG = "DairyMitraCamera"
        const val EXTRA_IMAGE_PATH = "image_path"
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_camera)

        cameraExecutor = Executors.newSingleThreadExecutor()

        initViews()
        setupListeners()

        if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            Toast.makeText(this, "Camera permission required to open viewfinder", Toast.LENGTH_SHORT).show()
            finish()
            return
        }

        viewFinder.post {
            startCamera()
        }
    }

    private fun initViews() {
        viewFinder = findViewById(R.id.viewFinder)
        ivCapturedPreview = findViewById(R.id.ivCapturedPreview)
        overlayFrameGuide = findViewById(R.id.overlayFrameGuide)
        liveControlsBar = findViewById(R.id.liveControlsBar)
        reviewControlsBar = findViewById(R.id.reviewControlsBar)
        btnCancel = findViewById(R.id.btnCancel)
        btnFlash = findViewById(R.id.btnFlash)
        btnSwitchCamera = findViewById(R.id.btnSwitchCamera)
        btnCapture = findViewById(R.id.btnCapture)
        btnRetake = findViewById(R.id.btnRetake)
        btnUsePhoto = findViewById(R.id.btnUsePhoto)
        pbLoading = findViewById(R.id.pbLoading)

        // Crucial for Vivo / custom OEM compatibility:
        // Use COMPATIBLE (TextureView) mode instead of SurfaceView to avoid black screen driver glitches
        viewFinder.implementationMode = PreviewView.ImplementationMode.COMPATIBLE
        viewFinder.scaleType = PreviewView.ScaleType.FILL_CENTER
    }

    private fun setupListeners() {
        btnCancel.setOnClickListener {
            cleanupTempFile()
            setResult(Activity.RESULT_CANCELED)
            finish()
        }

        btnFlash.setOnClickListener {
            toggleFlashMode()
        }

        btnSwitchCamera.setOnClickListener {
            toggleCameraFacing()
        }

        btnCapture.setOnClickListener {
            takePhoto()
        }

        btnRetake.setOnClickListener {
            resumeLiveCamera()
        }

        btnUsePhoto.setOnClickListener {
            confirmCapturedPhoto()
        }
    }

    private fun startCamera() {
        val cameraProviderFuture = ProcessCameraProvider.getInstance(this)
        cameraProviderFuture.addListener({
            try {
                cameraProvider = cameraProviderFuture.get()
                bindCameraUseCases()
            } catch (exc: Exception) {
                Log.e(TAG, "Use case binding failed", exc)
                Toast.makeText(this, "Failed to start camera: ${exc.message}", Toast.LENGTH_SHORT).show()
                finish()
            }
        }, ContextCompat.getMainExecutor(this))
    }

    private fun bindCameraUseCases() {
        val provider = cameraProvider ?: return

        // 1. Live Preview Use Case
        val preview = Preview.Builder()
            .build()
            .also {
                it.surfaceProvider = viewFinder.surfaceProvider
            }

        // 2. High Quality Image Capture Use Case
        val currentFlashMode = when (flashModeIndex) {
            1 -> ImageCapture.FLASH_MODE_ON
            2 -> ImageCapture.FLASH_MODE_OFF
            else -> ImageCapture.FLASH_MODE_AUTO
        }

        imageCapture = ImageCapture.Builder()
            .setCaptureMode(ImageCapture.CAPTURE_MODE_MINIMIZE_LATENCY)
            .setFlashMode(currentFlashMode)
            .build()

        try {
            provider.unbindAll()
            if (!provider.hasCamera(cameraSelector)) {
                cameraSelector = if (provider.hasCamera(CameraSelector.DEFAULT_BACK_CAMERA)) {
                    CameraSelector.DEFAULT_BACK_CAMERA
                } else if (provider.hasCamera(CameraSelector.DEFAULT_FRONT_CAMERA)) {
                    CameraSelector.DEFAULT_FRONT_CAMERA
                } else {
                    Toast.makeText(this, "No camera found on this device", Toast.LENGTH_SHORT).show()
                    finish()
                    return
                }
            }
            camera = provider.bindToLifecycle(
                this,
                cameraSelector,
                preview,
                imageCapture
            )
        } catch (exc: Exception) {
            Log.e(TAG, "Binding camera lifecycle failed", exc)
            Toast.makeText(this, "Camera not available: ${exc.message}", Toast.LENGTH_SHORT).show()
        }
    }

    private fun takePhoto() {
        val imageCapture = this.imageCapture ?: return

        btnCapture.isEnabled = false
        pbLoading.visibility = View.VISIBLE

        val photoFile = File(
            cacheDir,
            "milk_slip_${System.currentTimeMillis()}.jpg"
        )

        val outputOptions = ImageCapture.OutputFileOptions.Builder(photoFile).build()

        imageCapture.takePicture(
            outputOptions,
            cameraExecutor,
            object : ImageCapture.OnImageSavedCallback {
                override fun onImageSaved(outputFileResults: ImageCapture.OutputFileResults) {
                    capturedFile = photoFile
                    runOnUiThread {
                        pbLoading.visibility = View.GONE
                        btnCapture.isEnabled = true
                        showPhotoReview(photoFile)
                    }
                }

                override fun onError(exception: ImageCaptureException) {
                    Log.e(TAG, "Photo capture failed: ${exception.message}", exception)
                    runOnUiThread {
                        pbLoading.visibility = View.GONE
                        btnCapture.isEnabled = true
                        Toast.makeText(
                            this@CameraActivity,
                            "Failed to capture slip: ${exception.message}",
                            Toast.LENGTH_SHORT
                        ).show()
                    }
                }
            }
        )
    }

    private fun showPhotoReview(photoFile: File) {
        try {
            val bitmap = BitmapFactory.decodeFile(photoFile.absolutePath)
            if (bitmap != null) {
                ivCapturedPreview.setImageBitmap(bitmap)
                ivCapturedPreview.visibility = View.VISIBLE
                viewFinder.visibility = View.INVISIBLE
                overlayFrameGuide.visibility = View.GONE
                liveControlsBar.visibility = View.GONE
                reviewControlsBar.visibility = View.VISIBLE
            } else {
                Toast.makeText(this, "Could not decode captured photo", Toast.LENGTH_SHORT).show()
                resumeLiveCamera()
            }
        } catch (e: Exception) {
            Log.e(TAG, "Error displaying captured preview", e)
            resumeLiveCamera()
        }
    }

    private fun resumeLiveCamera() {
        cleanupTempFile()
        ivCapturedPreview.setImageDrawable(null)
        ivCapturedPreview.visibility = View.GONE
        viewFinder.visibility = View.VISIBLE
        overlayFrameGuide.visibility = View.VISIBLE
        liveControlsBar.visibility = View.VISIBLE
        reviewControlsBar.visibility = View.GONE
        btnCapture.isEnabled = true
        pbLoading.visibility = View.GONE
    }

    private fun confirmCapturedPhoto() {
        val file = capturedFile
        if (file != null && file.exists()) {
            val resultIntent = Intent().apply {
                data = Uri.fromFile(file)
                putExtra(EXTRA_IMAGE_PATH, file.absolutePath)
            }
            setResult(Activity.RESULT_OK, resultIntent)
            finish()
        } else {
            Toast.makeText(this, "Captured image not found", Toast.LENGTH_SHORT).show()
            resumeLiveCamera()
        }
    }

    private fun toggleFlashMode() {
        flashModeIndex = (flashModeIndex + 1) % 3
        when (flashModeIndex) {
            0 -> {
                btnFlash.text = "⚡A"
                imageCapture?.flashMode = ImageCapture.FLASH_MODE_AUTO
                Toast.makeText(this, "Flash: Auto", Toast.LENGTH_SHORT).show()
            }
            1 -> {
                btnFlash.text = "⚡ON"
                imageCapture?.flashMode = ImageCapture.FLASH_MODE_ON
                Toast.makeText(this, "Flash: On", Toast.LENGTH_SHORT).show()
            }
            else -> {
                btnFlash.text = "⚡OFF"
                imageCapture?.flashMode = ImageCapture.FLASH_MODE_OFF
                Toast.makeText(this, "Flash: Off", Toast.LENGTH_SHORT).show()
            }
        }
    }

    private fun toggleCameraFacing() {
        cameraSelector = if (cameraSelector == CameraSelector.DEFAULT_BACK_CAMERA) {
            CameraSelector.DEFAULT_FRONT_CAMERA
        } else {
            CameraSelector.DEFAULT_BACK_CAMERA
        }
        bindCameraUseCases()
    }

    private fun cleanupTempFile() {
        try {
            capturedFile?.let {
                if (it.exists()) {
                    it.delete()
                }
            }
        } catch (ignored: Exception) {}
        capturedFile = null
    }

    override fun onDestroy() {
        super.onDestroy()
        cameraExecutor.shutdown()
        cameraProvider?.unbindAll()
    }
}
