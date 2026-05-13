import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import Logo from '../assets/noternal-logo.png'
import { activateAccount, fetchCurrentUser } from "../utils/storage";

const ActivationPage = () => {
  const [searchParams] = useSearchParams();
  const [status, setStatus] = useState("Activating your account...");
  const [activationState, setActivationState] = useState("loading");
  const isError = activationState === "error";
  const isSuccess = activationState === "success";

  useEffect(() => {
    const token = searchParams.get("token") || "";

    const activate = async () => {
      if (!token) {
        setActivationState("error");
        setStatus("Activation token is missing.");
        return;
      }

      try {
        await activateAccount(token);
        try {
          await fetchCurrentUser();
        } catch {
          // The activation link can be opened outside the logged-in browser.
        }
        setActivationState("success");
        setStatus("Your account has been verified. You can continue using Noternal.");
      } catch (err) {
        setActivationState("error");
        setStatus(err.message || "Activation failed.");
      }
    };

    activate();
  }, [searchParams]);

  return (
    <div className="min-h-screen flex flex-col items-center justify-center bg-gradient-to-r from-[#17009b] via-[#7d32c9] to-[#e4dcf4] font-sans px-6 text-center">
      <img src={Logo} alt="App logo" className="mb-10 w-full max-w-sm" />
      <div className="w-full max-w-md rounded-2xl bg-white/95 p-7 shadow-xl">
        <h1 className={`text-2xl font-bold ${isError ? "text-red-600" : "text-[#3a2a7a]"}`}>
          {isError ? "Activation problem" : "Account activation"}
        </h1>
        <p className="mt-4 text-gray-700">{status}</p>
        {isSuccess && (
          <div className="mt-6 flex justify-center gap-3">
            <Link to="/home" className="rounded-full bg-[#5d3fd3] px-5 py-2 font-semibold text-white hover:bg-[#4a32a8]">
              Go to app
            </Link>
            <Link to="/login" className="rounded-full bg-[#eee8ff] px-5 py-2 font-semibold text-[#3a2a7a] hover:bg-[#ddd0ff]">
              Login
            </Link>
          </div>
        )}
        {isError && (
          <div className="mt-6">
            <Link to="/login" className="rounded-full bg-[#eee8ff] px-5 py-2 font-semibold text-[#3a2a7a] hover:bg-[#ddd0ff]">
              Back to login
            </Link>
          </div>
        )}
      </div>
    </div>
  );
};

export default ActivationPage;
