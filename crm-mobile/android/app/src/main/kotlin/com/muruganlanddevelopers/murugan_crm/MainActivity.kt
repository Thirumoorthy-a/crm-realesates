package com.muruganlanddevelopers.murugan_crm

import io.flutter.embedding.android.FlutterFragmentActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import android.media.AudioAttributes
import android.media.MediaPlayer

class MainActivity : FlutterFragmentActivity() {
    private var preview: MediaPlayer? = null
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "murugan_crm/alerts").setMethodCallHandler { call, result ->
            if (call.method != "previewSound") {
                result.notImplemented()
            } else {
                try {
                    preview?.release()
                    val resource = resources.getIdentifier("crm_alert", "raw", packageName)
                    val player = MediaPlayer()
                    preview = player
                    player.setAudioAttributes(AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build())
                    resources.openRawResourceFd(resource).use { descriptor ->
                        player.setDataSource(descriptor.fileDescriptor, descriptor.startOffset, descriptor.length)
                    }
                    player.setOnCompletionListener { it.release(); if (preview === it) preview = null }
                    player.prepare()
                    player.start()
                    result.success(null)
                } catch (error: Exception) {
                    preview?.release(); preview = null
                    result.error("SOUND_UNAVAILABLE", "Could not play the alert sound", null)
                }
            }
        }
    }
    override fun onDestroy() {
        preview?.release(); preview = null
        super.onDestroy()
    }
}
