# Preserve @JavascriptInterface methods exposed to Doto WebView
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}
-keepattributes JavascriptInterface
-keep class com.nihalvh.doto.MainActivity$DotoAndroidBridge { *; }
-keepclassmembers class com.nihalvh.doto.MainActivity$DotoAndroidBridge { *; }
