import React, { useEffect, useState, createContext } from 'react';
import './App.scss';
import { useNavigate, useLocation } from 'react-router-dom';
import useUserStore, { getUser } from './stores/userStore';
import RoutesWrapper from './routes/RoutesWrapper';
import { ToastContainer, toast } from 'react-toastify';
import { Loader } from './components/loader/Loader';

export const ToastContext = createContext({ toast });

function App() {
  const [canQuery, setCanQuery] = useState<boolean>(false);
  const navigate = useNavigate();
  const { fetch: originalFetch } = window;
  const { user } = useUserStore();
  const [isLoading, setIsLoading] = useState<boolean>(false);
  const { pathname } = useLocation();

  useEffect(() => {
    (async () => {
      window.fetch = async (...args) => {
        setIsLoading(true);
        const [url, options = {}] = args;

        if (options?.method?.toLowerCase() === 'patch' && options.headers instanceof Headers) {
          options.headers.set('Content-Type', 'application/merge-patch+json');
        }

        let response;
        let clonedResponse;
        try {
          response = await originalFetch(url, options);

          clonedResponse = response.clone();
          if (clonedResponse.ok === false) {
            const jsonResponse = await clonedResponse.json();
            let msg = '';
            if (jsonResponse.message) msg += jsonResponse.message + ' ';
            if (jsonResponse.violations) {
              for (const entry of jsonResponse.violations) {
                msg += `${entry['propertyPath']} : ${entry['message']} `;
              }
            }
            if (jsonResponse['hydra:description']) msg += jsonResponse['hydra:description'] + ' ';

            if (msg !== '') {
              toast.error(msg, {
                autoClose: 1000,
                theme: 'light',
              });
            }
          }
        } catch {
        } finally {
          setIsLoading(false);
          if (clonedResponse?.status === 401) {
            navigate('/logout');
          }
        }

        if (!response) throw new Error('Erreur réseau');

        return response;
      };

      if (user === null && localStorage.getItem('token') !== null) {
        await getUser();
      }

      setCanQuery(true);
    })();
  }, []);

  return (
    <>
      <ToastContext.Provider value={{ toast }}>
        <main className="min-vh-100">
          <RoutesWrapper canQuery={canQuery} />
        </main>

        <ToastContainer
          position="top-right"
          hideProgressBar={false}
          newestOnTop={false}
          closeOnClick={false}
          rtl={false}
          pauseOnFocusLoss
          draggable
          pauseOnHover
          theme="light"
        />

        {pathname !== '/' && (
          <div
            className="cursor-pointer fixed right-[50px] bottom-[50px] text-[#ccc6b9] bg-[#568672] w-[40px] h-[40px] flex justify-center items-center rounded-[50%] hover:bg-[#038674] hover:text-white"
            onClick={() => navigate(-1)}>
            <i className="bi bi-arrow-left"></i>
          </div>
        )}
      </ToastContext.Provider>

      {isLoading && <Loader />}
    </>
  );
}
export default App;
